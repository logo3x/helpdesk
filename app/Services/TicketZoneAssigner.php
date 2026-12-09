<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Elige el agente que recibe un ticket nuevo según la zona del
 * solicitante: agentes activos del departamento del ticket cuya gerencia
 * (zona) coincide, y entre ellos el que tiene menos tickets abiertos.
 */
class TicketZoneAssigner
{
    public function isEnabled(): bool
    {
        return (bool) config('tickets.zone_assignment.enabled', true);
    }

    /** Agente para el ticket, o null si no hay nadie en esa zona. */
    public function agentFor(Ticket $ticket): ?User
    {
        if (! $this->isEnabled() || blank($ticket->requester_zone) || $ticket->department_id === null) {
            return null;
        }

        return $this->candidatesQuery($ticket->department_id, $ticket->requester_zone)
            ->whereKeyNot($ticket->requester_id)
            ->withCount(['assignedTickets as open_tickets_count' => fn (Builder $query) => $query
                ->whereIn('status', array_map(fn (TicketStatus $status): string => $status->value, TicketStatus::openCases()))])
            ->orderBy('open_tickets_count')
            ->orderBy('id')
            ->first();
    }

    /**
     * Agentes que atienden una zona en un departamento.
     *
     * @return Builder<User>
     */
    public function candidatesQuery(int $departmentId, string $zone): Builder
    {
        return User::query()
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', (array) config('tickets.zone_assignment.roles', ['agente_soporte'])))
            ->where('department_id', $departmentId)
            ->where('management_area', $zone)
            ->where(fn (Builder $status) => $status
                ->whereNull('employment_status')
                ->orWhere('employment_status', '!=', 'terminated'));
    }
}
