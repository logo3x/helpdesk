<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TicketStatus: string implements HasColor, HasLabel
{
    case Nuevo = 'nuevo';
    case Asignado = 'asignado';
    case EnProgreso = 'en_progreso';
    case PendienteCliente = 'pendiente_cliente';
    case PorAprobar = 'por_aprobar';
    case Resuelto = 'resuelto';
    case Cerrado = 'cerrado';
    case Reabierto = 'reabierto';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nuevo => 'Nuevo',
            self::Asignado => 'Asignado',
            self::EnProgreso => 'En progreso',
            self::PendienteCliente => 'Pendiente cliente',
            self::PorAprobar => 'Por aprobar',
            self::Resuelto => 'Resuelto',
            self::Cerrado => 'Cerrado',
            self::Reabierto => 'Reabierto',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Nuevo => 'info',
            self::Asignado => 'primary',
            self::EnProgreso => 'warning',
            self::PendienteCliente => 'gray',
            self::PorAprobar => 'warning',
            self::Resuelto => 'success',
            self::Cerrado => 'gray',
            self::Reabierto => 'danger',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [
            self::Nuevo,
            self::Asignado,
            self::EnProgreso,
            self::PendienteCliente,
            self::PorAprobar,
            self::Reabierto,
        ], true);
    }

    /**
     * Estados que el equipo de soporte considera abiertos.
     *
     * @return list<self>
     */
    public static function openCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => $status->isOpen()));
    }

    /**
     * Etiqueta que ve el solicitante en el portal. Una resolución que el
     * coordinador aún no aprueba se muestra "En revisión", nunca como resuelta.
     */
    public function getRequesterLabel(): string
    {
        return match ($this) {
            self::PorAprobar => 'En revisión',
            default => $this->getLabel(),
        };
    }

    public function isClosed(): bool
    {
        return ! $this->isOpen();
    }
}
