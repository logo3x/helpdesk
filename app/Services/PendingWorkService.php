<?php

namespace App\Services;

use App\Enums\MaintenanceStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Filament\Soporte\Resources\KbArticles\KbArticleResource;
use App\Filament\Soporte\Resources\ScheduledMaintenances\ScheduledMaintenanceResource;
use App\Filament\Soporte\Resources\Tasks\TaskResource;
use App\Filament\Soporte\Resources\Tickets\TicketResource;
use App\Models\KbArticle;
use App\Models\ScheduledMaintenance;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Agrega los pendientes de una persona (tickets asignados, mantenimientos
 * programados, tareas y artículos KB propios en borrador) en una lista
 * homogénea de PendingWorkItem, y arma los conteos por agente y la
 * bandeja "Por aprobar" del coordinador.
 *
 * Alcance (nunca se confía en el cliente):
 *   - itemsFor() / summaryFor(): solo lo asignado a la persona.
 *   - teamOverview(): admin/super_admin todos los agentes y técnicos
 *     (filtro opcional por departamento); supervisor solo los de su
 *     departamento; cualquier otro rol, nadie.
 *   - approvalQueueFor(): solo lo que el usuario puede aprobar según los
 *     servicios de aprobación de cada módulo.
 *
 * Definiciones:
 *   - Vencido: abierto, sin pausa ni espera de aprobación, con la fecha
 *     límite pasada. Ticket = primera respuesta si aún no la tiene, si no
 *     resolución; mantenimiento = el día programado; tarea = due_at.
 *   - Vence en 48 h: igual pero la fecha límite cae en las próximas 48 h.
 *   - Devuelto: el coordinador rechazó la entrega y sigue abierta.
 */
class PendingWorkService
{
    /**
     * Roles cuyo trabajo se sigue en "Pendientes del equipo".
     *
     * @var array<int, string>
     */
    public const TEAM_ROLES = ['agente_soporte', 'tecnico_campo'];

    /**
     * Roles que ven "Mis pendientes".
     *
     * @var array<int, string>
     */
    public const PERSONAL_ROLES = ['agente_soporte', 'tecnico_campo', 'supervisor_soporte', 'admin', 'super_admin'];

    /** Ventana (días) para "completados" y "% a tiempo". */
    public const COMPLETED_WINDOW_DAYS = 30;

    public function __construct(
        protected TicketService $tickets,
        protected MaintenanceApprovalService $maintenances,
        protected TaskService $tasks,
    ) {}

    /**
     * Pendientes de $user ordenados por urgencia.
     *
     * @return Collection<int, PendingWorkItem>
     */
    public function itemsFor(User $user): Collection
    {
        return $this->sortByUrgency((new Collection)
            ->merge($this->ticketItemsFor($user))
            ->merge($this->maintenanceItemsFor($user))
            ->merge($this->taskItemsFor($user))
            ->merge($this->kbItemsFor($user)));
    }

    /**
     * Conteos de las tarjetas de "Mis pendientes".
     *
     * @return array{overdue: int, due_soon: int, awaiting: int, returned: int, total: int}
     */
    public function summaryFor(User $user): array
    {
        $counts = $this->openCountsFor([$user->id])[$user->id] ?? $this->emptyCounts();

        return [
            'overdue' => $counts['overdue'],
            'due_soon' => $counts['due_soon'],
            'awaiting' => $counts['awaiting'],
            'returned' => $counts['returned'],
            'total' => $counts['open'],
        ];
    }

    /** ¿Es $user coordinador (puede ver "Pendientes del equipo")? */
    public function isCoordinator(User $user): bool
    {
        return $user->hasAnyRole(User::APPROVER_ROLES);
    }

    /**
     * Agentes y técnicos activos que $coordinator puede seguir. Admin:
     * todos (o los de $departmentId); supervisor: los de su departamento
     * (se ignora $departmentId).
     *
     * @return Builder<User>
     */
    public function teamMembersQuery(User $coordinator, ?int $departmentId = null): Builder
    {
        $query = User::query()
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', self::TEAM_ROLES))
            ->whereKeyNot($coordinator->getKey())
            ->where(fn (Builder $status) => $status
                ->whereNull('employment_status')
                ->orWhere('employment_status', '!=', 'terminated'));

        if ($coordinator->hasAnyRole(['super_admin', 'admin'])) {
            return $query->when($departmentId, fn (Builder $q) => $q->where('department_id', $departmentId));
        }

        if ($coordinator->hasRole('supervisor_soporte') && $coordinator->department_id !== null) {
            return $query->where('department_id', $coordinator->department_id);
        }

        return $query->whereRaw('1 = 0');
    }

    /** ¿Puede $coordinator ver los pendientes de $agent? */
    public function canViewAgent(User $coordinator, User $agent): bool
    {
        return $this->teamMembersQuery($coordinator)->whereKey($agent->getKey())->exists();
    }

    /**
     * Resumen por agente del equipo de $coordinator, ordenado por vencidos.
     *
     * @return Collection<int, array{user: User, role: ?string, department: ?string, open: int, overdue: int, due_soon: int, awaiting: int, returned: int, completed: int, on_time: int, on_time_percent: ?int}>
     */
    public function teamOverview(User $coordinator, ?int $departmentId = null): Collection
    {
        $members = $this->teamMembersQuery($coordinator, $departmentId)
            ->with(['roles:id,name', 'department:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'department_id']);

        if ($members->isEmpty()) {
            return new Collection;
        }

        $ids = $members->modelKeys();
        $open = $this->openCountsFor($ids);
        $completed = $this->completedCountsFor($ids);

        return $members
            ->map(function (User $member) use ($open, $completed): array {
                $counts = $open[$member->id] ?? $this->emptyCounts();
                $done = $completed[$member->id] ?? ['completed' => 0, 'on_time' => 0];

                return [
                    'user' => $member,
                    'role' => $member->roleLabel(),
                    'department' => $member->department?->name,
                    'open' => $counts['open'],
                    'overdue' => $counts['overdue'],
                    'due_soon' => $counts['due_soon'],
                    'awaiting' => $counts['awaiting'],
                    'returned' => $counts['returned'],
                    'completed' => $done['completed'],
                    'on_time' => $done['on_time'],
                    'on_time_percent' => $done['completed'] > 0
                        ? (int) round($done['on_time'] * 100 / $done['completed'])
                        : null,
                ];
            })
            ->sortBy([['overdue', 'desc'], ['open', 'desc']])
            ->values()
            ->toBase();
    }

    /**
     * Tickets, mantenimientos y tareas "por aprobar" que $approver puede
     * aprobar o devolver, del que lleva más tiempo esperando al más reciente.
     * Un admin puede limitar la bandeja a $departmentId.
     *
     * @return Collection<int, PendingWorkItem>
     */
    public function approvalQueueFor(User $approver, ?int $departmentId = null): Collection
    {
        if (! $this->isCoordinator($approver)) {
            return new Collection;
        }

        $departmentId = $approver->hasAnyRole(['super_admin', 'admin']) ? $departmentId : null;

        $tickets = Ticket::query()
            ->awaitingApprovalFor($approver)
            ->when($departmentId, fn (Builder $q) => $q->where('department_id', $departmentId))
            ->with(['assignee:id,name', 'resolutionSubmittedBy:id,name'])
            ->get()
            ->filter(fn (Ticket $ticket): bool => $this->tickets->canApproveResolution($approver, $ticket))
            ->map(fn (Ticket $ticket): PendingWorkItem => $this->ticketItem($ticket));

        $maintenances = ScheduledMaintenance::query()
            ->awaitingApprovalFor($approver)
            ->with(['asset:id,asset_tag,hostname,type,manufacturer,model,department_id', 'agent:id,name,department_id', 'submittedBy:id,name,department_id'])
            ->get()
            ->filter(fn (ScheduledMaintenance $maintenance): bool => $this->maintenances->canApprove($approver, $maintenance)
                && ($departmentId === null || $maintenance->approvalDepartmentId() === $departmentId))
            ->map(fn (ScheduledMaintenance $maintenance): PendingWorkItem => $this->maintenanceItem($maintenance));

        $tasks = Task::query()
            ->awaitingApprovalFor($approver)
            ->with(['assignedTo:id,name,department_id'])
            ->get()
            ->filter(fn (Task $task): bool => $this->tasks->canApprove($approver, $task)
                && ($departmentId === null || $task->approvalDepartmentId() === $departmentId))
            ->map(fn (Task $task): PendingWorkItem => $this->taskItem($task));

        return (new Collection)
            ->merge($tickets->values())
            ->merge($maintenances->values())
            ->merge($tasks->values())
            ->sortBy(fn (PendingWorkItem $item): int => $item->submittedAt?->getTimestamp() ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * Número de entregas por aprobar para $approver (badge de navegación).
     */
    public function approvalCountFor(User $approver): int
    {
        if (! $this->isCoordinator($approver)) {
            return 0;
        }

        return Ticket::query()->awaitingApprovalFor($approver)->count()
            + ScheduledMaintenance::query()->awaitingApprovalFor($approver)->count()
            + Task::query()->awaitingApprovalFor($approver)->count();
    }

    /**
     * @param  Collection<int, PendingWorkItem>  $items
     * @return Collection<int, PendingWorkItem>
     */
    public function sortByUrgency(Collection $items): Collection
    {
        return $items
            ->sort(fn (PendingWorkItem $a, PendingWorkItem $b): int => $a->urgencyKey() <=> $b->urgencyKey())
            ->values();
    }

    /**
     * @return Collection<int, PendingWorkItem>
     */
    protected function ticketItemsFor(User $user): Collection
    {
        $tickets = Ticket::query()
            ->open()
            ->where('assigned_to_id', $user->id)
            ->with(['assignee:id,name', 'resolutionSubmittedBy:id,name'])
            ->get();

        $rejections = $this->lastTicketRejections($tickets->where('resolution_rejected_count', '>', 0)->modelKeys());

        return $tickets
            ->map(fn (Ticket $ticket): PendingWorkItem => $this->ticketItem($ticket, $rejections->get($ticket->id)))
            ->toBase();
    }

    /**
     * Último comentario de sistema "resolución devuelta" por ticket.
     *
     * @param  array<int, int>  $ticketIds
     * @return Collection<int, TicketComment>
     */
    protected function lastTicketRejections(array $ticketIds): Collection
    {
        if ($ticketIds === []) {
            return new Collection;
        }

        return TicketComment::query()
            ->whereIn('ticket_id', $ticketIds)
            ->where('event_type', 'resolution_rejected')
            ->orderByDesc('id')
            ->get(['id', 'ticket_id', 'body', 'created_at'])
            ->unique('ticket_id')
            ->keyBy('ticket_id')
            ->toBase();
    }

    protected function ticketItem(Ticket $ticket, ?TicketComment $lastRejection = null): PendingWorkItem
    {
        $isFirstResponse = $ticket->first_responded_at === null && $ticket->first_response_due_at !== null;
        $deadline = $isFirstResponse ? $ticket->first_response_due_at : $ticket->resolution_due_at;
        $isPaused = $ticket->status === TicketStatus::PendienteCliente || $ticket->paused_at !== null;
        $isAwaiting = $ticket->status === TicketStatus::PorAprobar;
        $isActive = ! $isPaused && ! $isAwaiting;

        $isReturned = ! $isAwaiting
            && (int) $ticket->resolution_rejected_count > 0
            && $ticket->resolution_submitted_at === null
            && ($ticket->reopened_at === null
                || ($lastRejection !== null && $lastRejection->created_at?->gte($ticket->reopened_at)));

        $returnReason = $isReturned ? $this->rejectionReasonFromComment($lastRejection) : null;

        [$isOverdue, $isDueSoon] = $this->deadlineFlags($deadline, $isActive);

        $conditions = [];

        if ($isReturned) {
            $conditions[] = $this->returnedCondition($returnReason);
        }

        if ($isAwaiting) {
            $conditions[] = $this->awaitingCondition();
        }

        if ($isPaused) {
            $conditions[] = $this->condition('SLA pausado: esperando al cliente', 'gray', 'heroicon-m-pause-circle');
        }

        if ($isFirstResponse && $isActive) {
            $conditions[] = $this->condition('Sin primera respuesta', 'info', 'heroicon-m-chat-bubble-left-ellipsis');
        }

        return new PendingWorkItem(
            type: PendingWorkItem::TYPE_TICKET,
            id: $ticket->id,
            reference: (string) $ticket->number,
            title: (string) $ticket->subject,
            priorityLabel: $ticket->priority?->getLabel(),
            priorityColor: $ticket->priority?->getColor(),
            statusLabel: $ticket->status->getLabel(),
            statusColor: (string) $ticket->status->getColor(),
            deadline: $deadline,
            deadlineLabel: $deadline === null ? null : ($isFirstResponse ? 'Primera respuesta' : 'Resolución'),
            isOverdue: $isOverdue,
            isDueSoon: $isDueSoon,
            isAwaitingApproval: $isAwaiting,
            isReturned: $isReturned,
            returnReason: $returnReason,
            progressPercent: null,
            conditions: $conditions,
            url: TicketResource::getUrl('view', ['record' => $ticket], panel: 'soporte'),
            assigneeId: $ticket->assigned_to_id,
            assigneeName: $ticket->assignee?->name,
            submittedAt: $isAwaiting ? $ticket->resolution_submitted_at : null,
            submittedByName: $isAwaiting ? ($ticket->resolutionSubmittedBy?->name ?? $ticket->assignee?->name) : null,
        );
    }

    /** Extrae el motivo del comentario "↩ Resolución devuelta … Motivo: X". */
    protected function rejectionReasonFromComment(?TicketComment $comment): ?string
    {
        if ($comment === null) {
            return null;
        }

        $body = (string) $comment->body;
        $reason = Str::contains($body, 'Motivo:') ? Str::after($body, 'Motivo:') : $body;

        return Str::limit(trim(strip_tags(str_replace('**', '', $reason))), 200) ?: null;
    }

    /**
     * @return Collection<int, PendingWorkItem>
     */
    protected function maintenanceItemsFor(User $user): Collection
    {
        return ScheduledMaintenance::query()
            ->whereIn('status', [MaintenanceStatus::Pendiente->value, MaintenanceStatus::PorAprobar->value])
            ->where('agent_id', $user->id)
            ->with(['asset:id,asset_tag,hostname,type,manufacturer,model,department_id', 'agent:id,name', 'submittedBy:id,name'])
            ->get()
            ->map(fn (ScheduledMaintenance $maintenance): PendingWorkItem => $this->maintenanceItem($maintenance))
            ->toBase();
    }

    protected function maintenanceItem(ScheduledMaintenance $maintenance): PendingWorkItem
    {
        $isPending = $maintenance->status === MaintenanceStatus::Pendiente;
        $isAwaiting = $maintenance->status === MaintenanceStatus::PorAprobar;
        $scheduledAt = $maintenance->scheduled_at;
        $deadline = $scheduledAt?->copy()->endOfDay();

        $isOverdue = $isPending && $scheduledAt !== null && $scheduledAt->lt(now()->startOfDay());
        $isDueSoon = $isPending && ! $isOverdue && $scheduledAt !== null
            && $scheduledAt->lte(now()->addHours(PendingWorkItem::DUE_SOON_HOURS));
        $isReturned = $maintenance->wasReturned();

        $conditions = [];

        if ($isReturned) {
            $conditions[] = $this->returnedCondition($maintenance->rejection_reason);
        }

        if ($isAwaiting) {
            $conditions[] = $this->awaitingCondition();
        }

        if ($isPending) {
            $conditions[] = $this->evidenceCondition();
        }

        $asset = $maintenance->asset;
        $assetName = trim(($asset?->manufacturer ?? '').' '.($asset?->model ?? ''));
        $frequency = $maintenance->frequency?->value;

        return new PendingWorkItem(
            type: PendingWorkItem::TYPE_MAINTENANCE,
            id: $maintenance->id,
            reference: $asset?->asset_tag ?: ($asset?->hostname ?: 'Activo #'.$maintenance->asset_id),
            title: 'Mantenimiento'.($frequency ? ' '.$frequency : '').($assetName !== '' ? ' · '.$assetName : ''),
            priorityLabel: null,
            priorityColor: null,
            statusLabel: $maintenance->status->label(),
            statusColor: $maintenance->status->color(),
            deadline: $deadline,
            deadlineLabel: $deadline === null ? null : 'Programado',
            isOverdue: $isOverdue,
            isDueSoon: $isDueSoon,
            isAwaitingApproval: $isAwaiting,
            isReturned: $isReturned,
            returnReason: $isReturned ? $maintenance->rejection_reason : null,
            progressPercent: (int) $maintenance->progress_percent,
            conditions: $conditions,
            url: ScheduledMaintenanceResource::getUrl('edit', ['record' => $maintenance], panel: 'soporte'),
            assigneeId: $maintenance->agent_id,
            assigneeName: $maintenance->agent?->name,
            submittedAt: $isAwaiting ? $maintenance->submitted_at : null,
            submittedByName: $isAwaiting ? ($maintenance->submittedBy?->name ?? $maintenance->agent?->name) : null,
        );
    }

    /**
     * @return Collection<int, PendingWorkItem>
     */
    protected function taskItemsFor(User $user): Collection
    {
        return Task::query()
            ->whereIn('status', [...TaskStatus::openValues(), TaskStatus::PorAprobar->value])
            ->forAssignee($user)
            ->with(['assignedTo:id,name,department_id'])
            ->get()
            ->map(fn (Task $task): PendingWorkItem => $this->taskItem($task))
            ->toBase();
    }

    protected function taskItem(Task $task): PendingWorkItem
    {
        $isAwaiting = $task->status === TaskStatus::PorAprobar;
        $isReturned = $task->wasReturned();

        $conditions = [];

        if ($isReturned) {
            $conditions[] = $this->returnedCondition($task->rejection_reason);
        }

        if ($isAwaiting) {
            $conditions[] = $this->awaitingCondition();
        }

        if ($task->requires_evidence && ! $isAwaiting) {
            $conditions[] = $this->evidenceCondition();
        }

        return new PendingWorkItem(
            type: PendingWorkItem::TYPE_TASK,
            id: $task->id,
            reference: (string) $task->title,
            title: Str::limit(trim(strip_tags((string) $task->description)), 140),
            priorityLabel: $task->priority?->getLabel(),
            priorityColor: $task->priority?->getColor(),
            statusLabel: $task->status->getLabel(),
            statusColor: $task->status->getColor(),
            deadline: $task->due_at,
            deadlineLabel: $task->due_at === null ? null : 'Fecha límite',
            isOverdue: $task->isOverdue(),
            isDueSoon: $task->isDueSoon(PendingWorkItem::DUE_SOON_HOURS),
            isAwaitingApproval: $isAwaiting,
            isReturned: $isReturned,
            returnReason: $isReturned ? $task->rejection_reason : null,
            progressPercent: (int) $task->progress_percent,
            conditions: $conditions,
            url: TaskResource::getUrl('edit', ['record' => $task], panel: 'soporte'),
            assigneeId: $task->assigned_to_id,
            assigneeName: $task->assignedTo?->name,
            submittedAt: $isAwaiting ? $task->submitted_at : null,
            submittedByName: $isAwaiting ? $task->assignedTo?->name : null,
        );
    }

    /**
     * Artículos KB de los que $user es autor y siguen en borrador (con o
     * sin solicitud de revisión). No tienen fecha límite.
     *
     * @return Collection<int, PendingWorkItem>
     */
    protected function kbItemsFor(User $user): Collection
    {
        return $this->kbDraftsQuery()
            ->where('author_id', $user->id)
            ->with(['category:id,name', 'author:id,name'])
            ->get()
            ->map(fn (KbArticle $article): PendingWorkItem => $this->kbItem($article))
            ->toBase();
    }

    /**
     * @return Builder<KbArticle>
     */
    protected function kbDraftsQuery(): Builder
    {
        return KbArticle::query()
            ->where('status', 'draft')
            ->where(fn (Builder $q) => $q->where('is_ai_suggestion', false)->orWhereNull('is_ai_suggestion'));
    }

    protected function kbItem(KbArticle $article): PendingWorkItem
    {
        $isAwaiting = $article->pending_review_at !== null;

        return new PendingWorkItem(
            type: PendingWorkItem::TYPE_KB,
            id: $article->id,
            reference: (string) $article->title,
            title: $article->category?->name ?? 'Sin categoría',
            priorityLabel: null,
            priorityColor: null,
            statusLabel: $isAwaiting ? 'En revisión' : 'Borrador',
            statusColor: $isAwaiting ? 'warning' : 'gray',
            deadline: null,
            deadlineLabel: null,
            isOverdue: false,
            isDueSoon: false,
            isAwaitingApproval: $isAwaiting,
            isReturned: false,
            returnReason: null,
            progressPercent: null,
            conditions: [$isAwaiting
                ? $this->condition('Enviado a revisión del supervisor', 'warning', 'heroicon-m-hand-raised')
                : $this->condition('Borrador: envíalo a revisión cuando esté listo', 'gray', 'heroicon-m-pencil-square')],
            url: KbArticleResource::getUrl('edit', ['record' => $article], panel: 'soporte'),
            assigneeId: $article->author_id,
            assigneeName: $article->author?->name,
            submittedAt: $isAwaiting ? $article->pending_review_at : null,
        );
    }

    /**
     * Conteos de pendientes abiertos por usuario con consultas agregadas
     * (una por módulo, sin importar cuántos usuarios sean).
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{open: int, overdue: int, due_soon: int, awaiting: int, returned: int}>
     */
    protected function openCountsFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $now = now();
        $soon = now()->addHours(PendingWorkItem::DUE_SOON_HOURS);
        $today = now()->startOfDay();
        $counts = [];

        $add = function (iterable $rows) use (&$counts): void {
            foreach ($rows as $row) {
                $userId = (int) $row->user_id;
                $counts[$userId] ??= $this->emptyCounts();

                foreach (['open', 'overdue', 'due_soon', 'awaiting', 'returned'] as $key) {
                    $counts[$userId][$key] += (int) ($row->{"n_{$key}"} ?? 0);
                }
            }
        };

        $awaitingTicket = TicketStatus::PorAprobar->value;
        $pausedTicket = TicketStatus::PendienteCliente->value;
        $ticketDeadline = 'CASE WHEN first_responded_at IS NULL AND first_response_due_at IS NOT NULL THEN first_response_due_at ELSE resolution_due_at END';
        $ticketActive = "status NOT IN ('{$awaitingTicket}', '{$pausedTicket}') AND paused_at IS NULL";
        $ticketReturned = "status <> '{$awaitingTicket}' AND resolution_rejected_count > 0 AND resolution_submitted_at IS NULL"
            .' AND (reopened_at IS NULL OR EXISTS (SELECT 1 FROM ticket_comments tc WHERE tc.ticket_id = tickets.id'
            ." AND tc.event_type = 'resolution_rejected' AND tc.deleted_at IS NULL AND tc.created_at >= tickets.reopened_at))";

        $add(Ticket::query()
            ->open()
            ->whereIn('assigned_to_id', $userIds)
            ->selectRaw(
                "assigned_to_id AS user_id, COUNT(*) AS n_open,
                SUM(CASE WHEN status = '{$awaitingTicket}' THEN 1 ELSE 0 END) AS n_awaiting,
                SUM(CASE WHEN {$ticketActive} AND ({$ticketDeadline}) < ? THEN 1 ELSE 0 END) AS n_overdue,
                SUM(CASE WHEN {$ticketActive} AND ({$ticketDeadline}) >= ? AND ({$ticketDeadline}) <= ? THEN 1 ELSE 0 END) AS n_due_soon,
                SUM(CASE WHEN {$ticketReturned} THEN 1 ELSE 0 END) AS n_returned",
                [$now, $now, $soon],
            )
            ->groupBy('assigned_to_id')
            ->toBase()
            ->get());

        $pendingMaintenance = MaintenanceStatus::Pendiente->value;
        $awaitingMaintenance = MaintenanceStatus::PorAprobar->value;

        $add(ScheduledMaintenance::query()
            ->whereIn('status', [$pendingMaintenance, $awaitingMaintenance])
            ->whereIn('agent_id', $userIds)
            ->selectRaw(
                "agent_id AS user_id, COUNT(*) AS n_open,
                SUM(CASE WHEN status = '{$awaitingMaintenance}' THEN 1 ELSE 0 END) AS n_awaiting,
                SUM(CASE WHEN status = '{$pendingMaintenance}' AND scheduled_at < ? THEN 1 ELSE 0 END) AS n_overdue,
                SUM(CASE WHEN status = '{$pendingMaintenance}' AND scheduled_at >= ? AND scheduled_at <= ? THEN 1 ELSE 0 END) AS n_due_soon,
                SUM(CASE WHEN status = '{$pendingMaintenance}' AND rejected_at IS NOT NULL AND rejection_reason IS NOT NULL AND rejection_reason <> '' THEN 1 ELSE 0 END) AS n_returned",
                [$today, $today, $soon],
            )
            ->groupBy('agent_id')
            ->toBase()
            ->get());

        $openTask = "status IN ('".implode("', '", TaskStatus::openValues())."')";
        $awaitingTask = TaskStatus::PorAprobar->value;

        $add(Task::query()
            ->whereIn('status', [...TaskStatus::openValues(), $awaitingTask])
            ->whereIn('assigned_to_id', $userIds)
            ->selectRaw(
                "assigned_to_id AS user_id, COUNT(*) AS n_open,
                SUM(CASE WHEN status = '{$awaitingTask}' THEN 1 ELSE 0 END) AS n_awaiting,
                SUM(CASE WHEN {$openTask} AND due_at IS NOT NULL AND due_at < ? THEN 1 ELSE 0 END) AS n_overdue,
                SUM(CASE WHEN {$openTask} AND due_at IS NOT NULL AND due_at >= ? AND due_at <= ? THEN 1 ELSE 0 END) AS n_due_soon,
                SUM(CASE WHEN {$openTask} AND rejected_at IS NOT NULL AND rejection_reason IS NOT NULL AND rejection_reason <> '' THEN 1 ELSE 0 END) AS n_returned",
                [$now, $now, $soon],
            )
            ->groupBy('assigned_to_id')
            ->toBase()
            ->get());

        $add($this->kbDraftsQuery()
            ->whereIn('author_id', $userIds)
            ->selectRaw(
                'author_id AS user_id, COUNT(*) AS n_open,
                SUM(CASE WHEN pending_review_at IS NOT NULL THEN 1 ELSE 0 END) AS n_awaiting',
            )
            ->groupBy('author_id')
            ->toBase()
            ->get());

        return $counts;
    }

    /**
     * Entregas completadas en los últimos 30 días y cuántas a tiempo:
     *   - Ticket: resuelto sin incumplir el SLA de resolución.
     *   - Mantenimiento: cumplido a más tardar el día programado.
     *   - Tarea: completada antes de su fecha límite (o sin fecha).
     * Lo aprobado cuenta con la fecha de entrega, no la de aprobación.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{completed: int, on_time: int}>
     */
    protected function completedCountsFor(array $userIds): array
    {
        $since = now()->subDays(self::COMPLETED_WINDOW_DAYS);
        $counts = [];

        $add = function (iterable $rows) use (&$counts): void {
            foreach ($rows as $row) {
                $userId = (int) $row->user_id;
                $counts[$userId] ??= ['completed' => 0, 'on_time' => 0];
                $counts[$userId]['completed'] += (int) $row->completed;
                $counts[$userId]['on_time'] += (int) $row->on_time;
            }
        };

        $add(Ticket::query()
            ->whereIn('assigned_to_id', $userIds)
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '>=', $since)
            ->selectRaw('assigned_to_id AS user_id, COUNT(*) AS completed,
                SUM(CASE WHEN resolution_breached = 1 THEN 0 ELSE 1 END) AS on_time')
            ->groupBy('assigned_to_id')
            ->toBase()
            ->get());

        $add(ScheduledMaintenance::query()
            ->where('status', MaintenanceStatus::Cumplido->value)
            ->whereIn('agent_id', $userIds)
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $since)
            ->selectRaw('agent_id AS user_id, COUNT(*) AS completed,
                SUM(CASE WHEN DATE(completed_at) <= DATE(scheduled_at) THEN 1 ELSE 0 END) AS on_time')
            ->groupBy('agent_id')
            ->toBase()
            ->get());

        $add(Task::query()
            ->where('status', TaskStatus::Completada->value)
            ->whereIn('assigned_to_id', $userIds)
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $since)
            ->selectRaw('assigned_to_id AS user_id, COUNT(*) AS completed,
                SUM(CASE WHEN due_at IS NULL OR completed_at <= due_at THEN 1 ELSE 0 END) AS on_time')
            ->groupBy('assigned_to_id')
            ->toBase()
            ->get());

        return $counts;
    }

    /**
     * @return array{open: int, overdue: int, due_soon: int, awaiting: int, returned: int}
     */
    protected function emptyCounts(): array
    {
        return ['open' => 0, 'overdue' => 0, 'due_soon' => 0, 'awaiting' => 0, 'returned' => 0];
    }

    /**
     * [vencido, vence en 48 h] para una fecha límite.
     *
     * @return array{0: bool, 1: bool}
     */
    protected function deadlineFlags(mixed $deadline, bool $isActive): array
    {
        if (! $isActive || $deadline === null) {
            return [false, false];
        }

        $isOverdue = $deadline->isPast();

        return [$isOverdue, ! $isOverdue && $deadline->lte(now()->addHours(PendingWorkItem::DUE_SOON_HOURS))];
    }

    /**
     * @return array{label: string, color: string, icon: string}
     */
    protected function condition(string $label, string $color, string $icon): array
    {
        return ['label' => $label, 'color' => $color, 'icon' => $icon];
    }

    /**
     * @return array{label: string, color: string, icon: string}
     */
    protected function returnedCondition(?string $reason): array
    {
        return $this->condition(
            filled($reason) ? 'Devuelto: '.Str::limit((string) $reason, 160) : 'Devuelto: revisa la corrección pedida',
            'danger',
            'heroicon-m-arrow-uturn-left',
        );
    }

    /**
     * @return array{label: string, color: string, icon: string}
     */
    protected function awaitingCondition(): array
    {
        return $this->condition('Por aprobar del coordinador', 'warning', 'heroicon-m-hand-raised');
    }

    /**
     * @return array{label: string, color: string, icon: string}
     */
    protected function evidenceCondition(): array
    {
        return $this->condition('Requiere evidencia', 'info', 'heroicon-m-paper-clip');
    }
}
