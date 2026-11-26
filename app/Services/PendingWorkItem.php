<?php

namespace App\Services;

use Carbon\CarbonInterface;

/**
 * Un pendiente homogéneo (ticket, mantenimiento, tarea o artículo KB) para
 * las vistas "Mis pendientes" y "Pendientes del equipo".
 *
 * Lo arma App\Services\PendingWorkService; la vista solo lo pinta.
 */
final readonly class PendingWorkItem
{
    public const TYPE_TICKET = 'ticket';

    public const TYPE_MAINTENANCE = 'maintenance';

    public const TYPE_TASK = 'task';

    public const TYPE_KB = 'kb';

    /** Horas antes de la fecha límite en que un pendiente "vence pronto". */
    public const DUE_SOON_HOURS = 48;

    /**
     * @param  list<array{label: string, color: string, icon: string}>  $conditions
     */
    public function __construct(
        public string $type,
        public int $id,
        public string $reference,
        public string $title,
        public ?string $priorityLabel,
        public ?string $priorityColor,
        public string $statusLabel,
        public string $statusColor,
        public ?CarbonInterface $deadline,
        public ?string $deadlineLabel,
        public bool $isOverdue,
        public bool $isDueSoon,
        public bool $isAwaitingApproval,
        public bool $isReturned,
        public ?string $returnReason,
        public ?int $progressPercent,
        public array $conditions,
        public string $url,
        public ?int $assigneeId,
        public ?string $assigneeName,
        public ?CarbonInterface $submittedAt = null,
        public ?string $submittedByName = null,
    ) {}

    /** Clave única del ítem (para wire:key y acciones). */
    public function key(): string
    {
        return "{$this->type}-{$this->id}";
    }

    public function typeLabel(): string
    {
        return self::labelForType($this->type);
    }

    public static function labelForType(string $type): string
    {
        return match ($type) {
            self::TYPE_TICKET => 'Ticket',
            self::TYPE_MAINTENANCE => 'Mantenimiento',
            self::TYPE_TASK => 'Tarea',
            self::TYPE_KB => 'Artículo KB',
            default => 'Pendiente',
        };
    }

    public function typeIcon(): string
    {
        return match ($this->type) {
            self::TYPE_TICKET => 'heroicon-o-ticket',
            self::TYPE_MAINTENANCE => 'heroicon-o-wrench-screwdriver',
            self::TYPE_TASK => 'heroicon-o-clipboard-document-check',
            default => 'heroicon-o-book-open',
        };
    }

    public function typeColor(): string
    {
        return match ($this->type) {
            self::TYPE_TICKET => 'primary',
            self::TYPE_MAINTENANCE => 'info',
            self::TYPE_TASK => 'success',
            default => 'gray',
        };
    }

    /**
     * Tono de la fecha límite: "danger" vencido, "warning" vence en 48 h,
     * "gray" el resto.
     */
    public function deadlineTone(): string
    {
        return match (true) {
            $this->isOverdue => 'danger',
            $this->isDueSoon => 'warning',
            default => 'gray',
        };
    }

    /**
     * Clave de orden por urgencia: devueltos primero, luego vencidos,
     * luego la fecha límite más cercana; sin fecha al final.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    public function urgencyKey(): array
    {
        return [
            $this->isReturned ? 0 : 1,
            $this->isOverdue ? 0 : 1,
            $this->deadline === null ? 1 : 0,
            $this->deadline?->getTimestamp() ?? PHP_INT_MAX,
        ];
    }
}
