<?php

namespace App\Filament\Soporte\Pages;

use App\Filament\Concerns\HasHelpLabels;
use App\Models\User;
use App\Services\PendingWorkItem;
use App\Services\PendingWorkService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * "Mis pendientes": todo lo asignado a la persona en un solo lugar
 * (tickets, mantenimientos, tareas y artículos KB en borrador), ordenado
 * por urgencia: devueltos, vencidos y luego la fecha límite más cercana.
 *
 * Cada usuario ve solo lo suyo; la agregación vive en PendingWorkService.
 */
class MyPendingWork extends Page
{
    use HasHelpLabels;

    /**
     * Filtros por tipo permitidos (valor => etiqueta).
     *
     * @var array<string, string>
     */
    public const TYPE_FILTERS = [
        'all' => 'Todos',
        PendingWorkItem::TYPE_TICKET => 'Tickets',
        PendingWorkItem::TYPE_MAINTENANCE => 'Mantenimientos',
        PendingWorkItem::TYPE_TASK => 'Tareas',
        PendingWorkItem::TYPE_KB => 'KB',
    ];

    /**
     * Filtros por estado permitidos (valor => etiqueta).
     *
     * @var array<string, string>
     */
    public const STATE_FILTERS = [
        'all' => 'Todos',
        'open' => 'Abiertos',
        'awaiting' => 'Por aprobar',
        'returned' => 'Devueltos',
    ];

    protected string $view = 'filament.soporte.pages.my-pending-work';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $navigationLabel = 'Mis pendientes';

    protected static ?string $title = 'Mis pendientes';

    protected static ?int $navigationSort = -4;

    protected static ?string $slug = 'mis-pendientes';

    #[Url(as: 'tipo')]
    public string $type = 'all';

    #[Url(as: 'estado')]
    public string $state = 'all';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(PendingWorkService::PERSONAL_ROLES) ?? false;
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
        return Width::SevenExtraLarge;
    }

    public function getSubheading(): ?string
    {
        return 'Tus tickets, mantenimientos, tareas y artículos KB pendientes, del más urgente al menos urgente.';
    }

    /**
     * Badge: vencidos (rojo) o, si no hay, el total abierto.
     */
    public static function getNavigationBadge(): ?string
    {
        $summary = static::navigationSummary();

        if ($summary === null) {
            return null;
        }

        $count = $summary['overdue'] > 0 ? $summary['overdue'] : $summary['total'];

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return (static::navigationSummary()['overdue'] ?? 0) > 0 ? 'danger' : 'gray';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $summary = static::navigationSummary();

        if ($summary === null) {
            return null;
        }

        return $summary['overdue'] > 0
            ? "{$summary['overdue']} vencidos"
            : "{$summary['total']} pendientes abiertos";
    }

    /**
     * @return array{overdue: int, due_soon: int, awaiting: int, returned: int, total: int}|null
     */
    protected static function navigationSummary(): ?array
    {
        $user = auth()->user();

        if (! $user instanceof User || ! static::canAccess()) {
            return null;
        }

        return app(PendingWorkService::class)->summaryFor($user);
    }

    public function setType(string $type): void
    {
        $this->type = array_key_exists($type, self::TYPE_FILTERS) ? $type : 'all';
    }

    public function setState(string $state): void
    {
        $this->state = array_key_exists($state, self::STATE_FILTERS) ? $state : 'all';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $service = app(PendingWorkService::class);

        $all = $service->itemsFor($user);

        return [
            'summary' => $service->summaryFor($user),
            'items' => static::applyFilters($all, $this->type, $this->state),
            'typeCounts' => $all->countBy(fn (PendingWorkItem $item): string => $item->type)->put('all', $all->count()),
            'typeFilters' => self::TYPE_FILTERS,
            'stateFilters' => self::STATE_FILTERS,
            'activeType' => array_key_exists($this->type, self::TYPE_FILTERS) ? $this->type : 'all',
            'activeState' => array_key_exists($this->state, self::STATE_FILTERS) ? $this->state : 'all',
            'help' => [
                'overdue' => 'Pendientes abiertos cuya fecha límite ya pasó. No cuenta lo que espera aprobación ni los tickets en pausa esperando al cliente.',
                'due_soon' => 'Pendientes abiertos cuya fecha límite cae en las próximas 48 horas.',
                'awaiting' => 'Entregas que hiciste y esperan el visto bueno del coordinador (incluye artículos KB enviados a revisión).',
                'returned' => 'Entregas que el coordinador te devolvió con un motivo: corrígelas y vuelve a entregarlas.',
            ],
        ];
    }

    /**
     * Aplica los filtros de tipo y estado (valores desconocidos = todos).
     *
     * @param  Collection<int, PendingWorkItem>  $items
     * @return Collection<int, PendingWorkItem>
     */
    public static function applyFilters(Collection $items, string $type, string $state): Collection
    {
        return $items
            ->when(
                $type !== 'all' && array_key_exists($type, self::TYPE_FILTERS),
                fn (Collection $c) => $c->filter(fn (PendingWorkItem $item): bool => $item->type === $type),
            )
            ->filter(fn (PendingWorkItem $item): bool => match ($state) {
                'open' => ! $item->isAwaitingApproval,
                'awaiting' => $item->isAwaitingApproval,
                'returned' => $item->isReturned,
                default => true,
            })
            ->values();
    }
}
