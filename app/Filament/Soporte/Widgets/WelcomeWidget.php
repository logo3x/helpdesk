<?php

namespace App\Filament\Soporte\Widgets;

use App\Enums\MaintenanceStatus;
use App\Enums\TicketStatus;
use App\Filament\Soporte\Pages\MyPendingWork;
use App\Filament\Soporte\Pages\TeamPendingWork;
use App\Filament\Soporte\Resources\ScheduledMaintenances\ScheduledMaintenanceResource;
use App\Filament\Soporte\Resources\Tasks\TaskResource;
use App\Models\ScheduledMaintenance;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\PendingWorkService;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Saludo del escritorio de /soporte con accesos a lo que el usuario
 * tiene a cargo: todas las tarjetas tienen el mismo tamaño y estilo, y
 * el estado (vencidos, al día) se indica en la línea inferior.
 */
class WelcomeWidget extends Widget
{
    /**
     * Se pinta junto con el Escritorio. En carga diferida quedaba como una
     * tarjeta en blanco mientras el servidor atendía otras peticiones.
     */
    protected static bool $isLazy = false;

    protected string $view = 'filament.soporte.widgets.welcome-widget';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    /**
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        $greeting = match (true) {
            now()->hour < 12 => 'Buenos días',
            now()->hour < 18 => 'Buenas tardes',
            default => 'Buenas noches',
        };

        $firstName = explode(' ', (string) $user?->name)[0] ?? '';

        return [
            'greeting' => $greeting,
            'firstName' => $firstName,
            'fullName' => $user?->name,
            'roleLabel' => $user?->roleLabel() ?? 'Usuario',
            'tiles' => $user ? $this->tiles($user) : [],
        ];
    }

    /**
     * Tarjetas del saludo, en orden.
     *
     * @return list<array{label: string, count: int, note: string, tone: string, url: string, icon: string}>
     */
    protected function tiles(User $user): array
    {
        $pendingWork = app(PendingWorkService::class);
        $isOperational = $user->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte', 'agente_soporte', 'tecnico_campo']);
        $tiles = [];

        if ($isOperational) {
            $summary = $pendingWork->summaryFor($user);

            $tiles[] = $this->tile(
                label: 'mis pendientes',
                count: $summary['total'],
                overdue: $summary['overdue'],
                url: MyPendingWork::getUrl(),
                icon: 'heroicon-o-inbox-stack',
                extraNote: $summary['returned'] > 0 ? "{$summary['returned']} devuelto".($summary['returned'] === 1 ? '' : 's') : null,
            );
        }

        $tiles[] = $this->tile(
            label: 'tickets a tu cargo',
            count: $this->openTicketsQuery($user)->count(),
            overdue: $this->openTicketsQuery($user)->where('resolution_due_at', '<', now())->whereNull('paused_at')->count(),
            url: route('filament.soporte.resources.tickets.index', ['tableFilters' => ['only_open' => ['isActive' => '1'], 'assigned_to_me' => ['isActive' => '1']]]),
            icon: 'heroicon-o-ticket',
        );

        if ($isOperational) {
            $maintenances = ScheduledMaintenance::query()
                ->where('agent_id', $user->id)
                ->where('status', MaintenanceStatus::Pendiente->value);

            $tiles[] = $this->tile(
                label: 'mantenimientos',
                count: (clone $maintenances)->count(),
                overdue: (clone $maintenances)->where('scheduled_at', '<', now()->startOfDay())->count(),
                url: ScheduledMaintenanceResource::getUrl(),
                icon: 'heroicon-o-wrench-screwdriver',
            );

            $tasks = Task::query()->forAssignee($user)->open();

            $tiles[] = $this->tile(
                label: 'tareas',
                count: (clone $tasks)->count(),
                overdue: (clone $tasks)->where('due_at', '<', now())->count(),
                url: TaskResource::getUrl(),
                icon: 'heroicon-o-clipboard-document-check',
            );
        }

        if ($pendingWork->isCoordinator($user)) {
            $awaiting = $pendingWork->approvalCountFor($user);

            $tiles[] = [
                'label' => 'por aprobar',
                'count' => $awaiting,
                'note' => $awaiting > 0 ? 'Revisa la bandeja' : 'Nada pendiente',
                'tone' => $awaiting > 0 ? 'warning' : 'muted',
                'url' => TeamPendingWork::getUrl(),
                'icon' => 'heroicon-o-check-badge',
            ];
        }

        return $tiles;
    }

    /**
     * Tickets abiertos asignados al usuario, sin los que esperan aprobación
     * (esos aparecen en "Mis pendientes"). Mismo alcance por departamento
     * que el listado, para que el número coincida al hacer clic.
     *
     * @return Builder<Ticket>
     */
    protected function openTicketsQuery(User $user): Builder
    {
        $statuses = collect(TicketStatus::openCases())
            ->reject(fn (TicketStatus $status): bool => $status === TicketStatus::PorAprobar)
            ->map(fn (TicketStatus $status): string => $status->value)
            ->all();

        return Ticket::query()
            ->where('assigned_to_id', $user->id)
            ->whereIn('status', $statuses)
            ->when(
                ! $user->hasAnyRole(['super_admin', 'admin']) && $user->department_id,
                fn ($query) => $query->where('department_id', $user->department_id),
            );
    }

    /**
     * @return array{label: string, count: int, note: string, tone: string, url: string, icon: string}
     */
    protected function tile(string $label, int $count, int $overdue, string $url, string $icon, ?string $extraNote = null): array
    {
        [$note, $tone] = match (true) {
            $overdue > 0 => [$overdue.' vencido'.($overdue === 1 ? '' : 's'), 'danger'],
            $extraNote !== null => [$extraNote, 'warning'],
            $count > 0 => ['Al día', 'success'],
            default => ['Sin pendientes', 'muted'],
        };

        return compact('label', 'count', 'note', 'tone', 'url', 'icon');
    }
}
