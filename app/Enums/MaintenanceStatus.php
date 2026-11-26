<?php

namespace App\Enums;

/**
 * Estados posibles de un mantenimiento programado (ScheduledMaintenance).
 *
 * `PorAprobar`: el agente/técnico lo marcó como cumplido (con evidencia)
 * y espera la aprobación de un supervisor de su departamento o de un
 * administrador. No cuenta como cumplido ni como vencido-incumplido.
 */
enum MaintenanceStatus: string
{
    case Pendiente = 'pendiente';
    case PorAprobar = 'por_aprobar';
    case Cumplido = 'cumplido';
    case NoCumplido = 'no_cumplido';

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::PorAprobar => 'Por aprobar',
            self::Cumplido => 'Cumplido',
            self::NoCumplido => 'No cumplido',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pendiente => 'gray',
            self::PorAprobar => 'warning',
            self::Cumplido => 'success',
            self::NoCumplido => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Pendiente => 'heroicon-o-clock',
            self::PorAprobar => 'heroicon-o-hand-raised',
            self::Cumplido => 'heroicon-o-check-badge',
            self::NoCumplido => 'heroicon-o-x-circle',
        };
    }

    /** Cerrado = cumplido o no cumplido (dispara el siguiente ciclo). */
    public function isClosed(): bool
    {
        return in_array($this, [self::Cumplido, self::NoCumplido], true);
    }

    /** Abierto = aún no cierra el ciclo (pendiente o esperando aprobación). */
    public function isOpen(): bool
    {
        return ! $this->isClosed();
    }

    /**
     * Opciones value => label para selects y filtros.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])
            ->all();
    }
}
