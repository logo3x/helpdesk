<?php

namespace App\Filament\Soporte\Pages;

use App\Filament\Concerns\HasHelpLabels;
use App\Models\Department;
use App\Models\ScheduledMaintenance;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\MaintenanceApprovalService;
use App\Services\PendingWorkItem;
use App\Services\PendingWorkService;
use App\Services\TaskService;
use App\Services\TicketService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * "Pendientes del equipo" para coordinadores (supervisor, admin, super_admin).
 *
 * - Bandeja "Por aprobar": tickets, mantenimientos y tareas entregados que
 *   el usuario puede aprobar o devolver, con acciones directas.
 * - Tabla por agente/técnico con abiertos, vencidos, por vencer, por
 *   aprobar, devueltos, completados en 30 días y % a tiempo.
 * - Detalle de un agente (?agent=ID) con la misma lista de "Mis pendientes".
 *
 * Alcance: el supervisor solo ve y aprueba lo de su departamento; el
 * admin ve todo (con filtro por departamento). Cada acción vuelve a
 * verificar el permiso en el servidor con los servicios de aprobación.
 */
class TeamPendingWork extends Page
{
    use HasHelpLabels;

    /**
     * Columnas por las que se puede ordenar la tabla del equipo.
     *
     * @var array<int, string>
     */
    public const SORTABLE_COLUMNS = ['name', 'open', 'overdue', 'due_soon', 'awaiting', 'returned', 'completed', 'on_time_percent'];

    protected string $view = 'filament.soporte.pages.team-pending-work';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Pendientes del equipo';

    protected static ?string $title = 'Pendientes del equipo';

    protected static ?int $navigationSort = -3;

    protected static ?string $slug = 'pendientes-equipo';

    /** Agente cuyo detalle se muestra; se valida contra el alcance en cada render. */
    #[Url(as: 'agent')]
    public ?int $agent = null;

    /** Filtro por departamento (solo admin/super_admin; el supervisor queda fijo en el suyo). */
    #[Url(as: 'departamento')]
    public ?int $department = null;

    #[Url(as: 'orden')]
    public string $sort = 'overdue';

    #[Url(as: 'dir')]
    public string $direction = 'desc';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(User::APPROVER_ROLES) ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    /** Filament solo revisa canAccess() al montar; se repite en cada petición. */
    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function getSubheading(): ?string
    {
        return $this->isAdmin()
            ? 'Entregas por aprobar y carga de trabajo de los agentes y técnicos.'
            : 'Entregas por aprobar y carga de trabajo de los agentes y técnicos de tu departamento.';
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User || ! static::canAccess()) {
            return null;
        }

        $count = app(PendingWorkService::class)->approvalCountFor($user);

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Entregas por aprobar';
    }

    public function showAgent(?int $agentId = null): void
    {
        $this->agent = $agentId;
    }

    public function sortTeam(string $column): void
    {
        if (! in_array($column, self::SORTABLE_COLUMNS, true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->direction = $this->direction === 'desc' ? 'asc' : 'desc';

            return;
        }

        $this->sort = $column;
        $this->direction = $column === 'name' ? 'asc' : 'desc';
    }

    public function updatedDepartment(): void
    {
        $this->agent = null;
    }

    public function approveItemAction(): Action
    {
        return Action::make('approveItem')
            ->label('Aprobar')
            ->icon('heroicon-m-check')
            ->color('success')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => 'Aprobar '.mb_strtolower(PendingWorkItem::labelForType((string) ($arguments['type'] ?? ''))))
            ->modalDescription('La entrega se da por cerrada y se avisa a quien la hizo.')
            ->modalSubmitActionLabel('Aprobar')
            ->action(fn (array $arguments) => $this->reviewItem($arguments, approve: true));
    }

    public function rejectItemAction(): Action
    {
        return Action::make('rejectItem')
            ->label('Devolver')
            ->icon('heroicon-m-arrow-uturn-left')
            ->color('danger')
            ->size('sm')
            ->modalHeading(fn (array $arguments): string => 'Devolver '.mb_strtolower(PendingWorkItem::labelForType((string) ($arguments['type'] ?? ''))))
            ->modalDescription('Vuelve a quien lo entregó con el motivo para que lo corrija.')
            ->modalSubmitActionLabel('Devolver')
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo de la devolución')
                    ->placeholder('Ej.: falta la foto del equipo funcionando.')
                    ->required()
                    ->minLength(5)
                    ->maxLength(1000)
                    ->rows(4),
            ])
            ->action(fn (array $arguments, array $data) => $this->reviewItem($arguments, approve: false, reason: (string) ($data['reason'] ?? '')));
    }

    /**
     * Aprueba o devuelve un ítem de la bandeja. El permiso lo verifica el
     * servicio de cada módulo con el usuario autenticado; los argumentos
     * del cliente solo identifican el registro.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function reviewItem(array $arguments, bool $approve, ?string $reason = null): void
    {
        /** @var User $user */
        $user = auth()->user();
        $type = (string) ($arguments['type'] ?? '');
        $id = (int) ($arguments['id'] ?? 0);
        $failureTitle = $approve ? 'No se pudo aprobar' : 'No se pudo devolver';

        try {
            match ($type) {
                PendingWorkItem::TYPE_TICKET => $approve
                    ? app(TicketService::class)->approveResolution(Ticket::query()->findOrFail($id), $user)
                    : app(TicketService::class)->rejectResolution(Ticket::query()->findOrFail($id), $user, (string) $reason),
                PendingWorkItem::TYPE_MAINTENANCE => $approve
                    ? app(MaintenanceApprovalService::class)->approve(ScheduledMaintenance::query()->findOrFail($id), $user)
                    : app(MaintenanceApprovalService::class)->reject(ScheduledMaintenance::query()->findOrFail($id), $user, (string) $reason),
                PendingWorkItem::TYPE_TASK => $approve
                    ? app(TaskService::class)->approve(Task::query()->findOrFail($id), $user)
                    : app(TaskService::class)->reject(Task::query()->findOrFail($id), $user, (string) $reason),
                default => throw new AuthorizationException,
            };
        } catch (AuthorizationException|ModelNotFoundException) {
            Notification::make()
                ->title($failureTitle)
                ->body('No tienes permiso sobre esta entrega o ya fue revisada.')
                ->danger()
                ->send();

            return;
        } catch (ValidationException $exception) {
            Notification::make()
                ->title($failureTitle)
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title($approve ? 'Entrega aprobada' : 'Entrega devuelta')
            ->body($approve ? 'Se avisó a quien la entregó.' : 'Se avisó a quien la entregó con el motivo.')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $service = app(PendingWorkService::class);
        $departmentId = $this->isAdmin() ? $this->department : null;

        $team = $service->teamOverview($user, $departmentId);
        $sort = in_array($this->sort, self::SORTABLE_COLUMNS, true) ? $this->sort : 'overdue';
        $descending = $this->direction !== 'asc';

        $team = $team
            ->sortBy(
                fn (array $row): mixed => $sort === 'name'
                    ? mb_strtolower($row['user']->name)
                    : ($row[$sort] ?? -1),
                SORT_REGULAR,
                $descending,
            )
            ->values();

        $selectedAgent = null;
        $agentItems = collect();
        $agentDenied = false;

        if ($this->agent !== null) {
            $candidate = User::query()->find($this->agent);

            if ($candidate !== null && $service->canViewAgent($user, $candidate)) {
                $selectedAgent = $candidate;
                $agentItems = $service->itemsFor($candidate);
            } else {
                $agentDenied = true;
            }
        }

        return [
            'isAdmin' => $this->isAdmin(),
            'departments' => $this->isAdmin() ? Department::query()->orderBy('name')->pluck('name', 'id') : collect(),
            'queue' => $service->approvalQueueFor($user, $departmentId),
            'team' => $team,
            'sortState' => ['column' => $sort, 'direction' => $descending ? 'desc' : 'asc'],
            'selectedAgent' => $selectedAgent,
            'agentItems' => $agentItems,
            'agentDenied' => $agentDenied,
            'help' => [
                'agent' => 'Agentes y técnicos activos'.($this->isAdmin() ? '.' : ' de tu departamento.').' Haz clic en una fila para ver sus pendientes.',
                'open' => 'Pendientes sin cerrar: tickets abiertos asignados, mantenimientos pendientes o por aprobar, tareas abiertas o por aprobar y artículos KB en borrador.',
                'overdue' => 'Pendientes con la fecha límite vencida (sin contar lo que espera aprobación ni los tickets en pausa esperando al cliente).',
                'due_soon' => 'Pendientes cuya fecha límite cae en las próximas 48 horas.',
                'awaiting' => 'Entregas que esperan el visto bueno de un coordinador (incluye artículos KB enviados a revisión).',
                'returned' => 'Entregas devueltas por el coordinador que el agente aún no corrige.',
                'completed' => 'Tickets resueltos, mantenimientos cumplidos y tareas completadas en los últimos '.PendingWorkService::COMPLETED_WINDOW_DAYS.' días.',
                'on_time' => '% a tiempo = completados a tiempo ÷ completados en los últimos '.PendingWorkService::COMPLETED_WINDOW_DAYS.' días. '
                    .'Ticket: resuelto sin incumplir el SLA de resolución. Mantenimiento: cumplido a más tardar el día programado. '
                    .'Tarea: completada antes de su fecha límite (o sin fecha). Lo aprobado cuenta con la fecha de entrega, no con la de aprobación.',
                'queue' => 'Entregas que puedes aprobar o devolver, de la que lleva más tiempo esperando a la más reciente.',
            ],
        ];
    }

    protected function isAdmin(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
