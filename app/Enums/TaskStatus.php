<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Estados de una tarea libre (App\Models\Task).
 *
 *   pendiente → en_progreso → (entrega) → completada
 *                              └─ agente/técnico → por_aprobar → completada | en_progreso (devuelta)
 *   cualquiera abierta → cancelada (creador o aprobador)
 */
enum TaskStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pendiente = 'pendiente';
    case EnProgreso = 'en_progreso';
    case PorAprobar = 'por_aprobar';
    case Completada = 'completada';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::EnProgreso => 'En progreso',
            self::PorAprobar => 'Por aprobar',
            self::Completada => 'Completada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendiente => 'gray',
            self::EnProgreso => 'info',
            self::PorAprobar => 'warning',
            self::Completada => 'success',
            self::Cancelada => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Pendiente => 'heroicon-o-clock',
            self::EnProgreso => 'heroicon-o-arrow-path',
            self::PorAprobar => 'heroicon-o-hand-raised',
            self::Completada => 'heroicon-o-check-badge',
            self::Cancelada => 'heroicon-o-x-circle',
        };
    }

    /** Abierta = el asignado todavía tiene que trabajarla (pendiente o en progreso). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Pendiente, self::EnProgreso], true);
    }

    /** Final = ya no admite cambios (completada o cancelada). */
    public function isFinal(): bool
    {
        return in_array($this, [self::Completada, self::Cancelada], true);
    }

    /**
     * Valores de los estados abiertos (para whereIn).
     *
     * @return array<int, string>
     */
    public static function openValues(): array
    {
        return [self::Pendiente->value, self::EnProgreso->value];
    }
}
