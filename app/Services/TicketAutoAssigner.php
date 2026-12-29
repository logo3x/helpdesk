<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Elige el agente que recibe un ticket nuevo:
 *
 *   1. Contrato: agentes que atienden el contrato del solicitante.
 *   2. Zona: si el contrato no tiene agentes, los de la zona del solicitante.
 *
 * En ambos casos solo agentes activos del departamento del ticket, y entre
 * ellos el que tiene menos tickets abiertos.
 */
class TicketAutoAssigner
{
    public function isEnabled(): bool
    {
        return (bool) config('tickets.zone_assignment.enabled', true);
    }

    /** Agente para el ticket, o null si nadie atiende su contrato ni su zona. */
    public function agentFor(Ticket $ticket): ?User
    {
        if (! $this->isEnabled() || $ticket->department_id === null) {
            return null;
        }

        if ($ticket->requester_project_id !== null) {
            $agent = $this->leastLoaded(
                $this->eligibleAgents($ticket)
                    ->whereHas('attendedProjects', fn (Builder $projects) => $projects->whereKey($ticket->requester_project_id)),
            );

            if ($agent !== null) {
                return $agent;
            }
        }

        if (filled($ticket->requester_zone)) {
            return $this->leastLoaded(
                $this->eligibleAgents($ticket)->where('management_area', $ticket->requester_zone),
            );
        }

        return null;
    }

    /**
     * Agentes activos del departamento del ticket con un rol que recibe
     * tickets automáticamente (sin contar al propio solicitante).
     *
     * @return Builder<User>
     */
    protected function eligibleAgents(Ticket $ticket): Builder
    {
        return User::query()
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', (array) config('tickets.zone_assignment.roles', ['agente_soporte'])))
            ->where('department_id', $ticket->department_id)
            ->whereKeyNot($ticket->requester_id)
            ->where(fn (Builder $status) => $status
                ->whereNull('employment_status')
                ->orWhere('employment_status', '!=', 'terminated'));
    }

    /**
     * @param  Builder<User>  $agents
     */
    protected function leastLoaded(Builder $agents): ?User
    {
        $openStatuses = array_map(fn (TicketStatus $status): string => $status->value, TicketStatus::openCases());

        return $agents
            ->withCount(['assignedTickets as open_tickets_count' => fn (Builder $query) => $query->whereIn('status', $openStatuses)])
            ->orderBy('open_tickets_count')
            ->orderBy('id')
            ->first();
    }
}
