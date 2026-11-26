<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Concerns\BuildsFilamentDatabasePayload;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa al coordinador del departamento (o a los administradores si no
 * hay coordinador activo) que un agente resolvió un ticket y la
 * resolución espera su aprobación antes de avisar al solicitante.
 */
class TicketResolutionSubmittedNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(
        public Ticket $ticket,
        public ?User $submittedBy = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $agent = $this->agentName();

        return (new MailMessage)
            ->subject("[{$this->ticket->number}] Resolución por aprobar: {$this->ticket->subject}")
            ->greeting("Hola {$notifiable->name},")
            ->line("{$agent} marcó como resuelto este ticket y la resolución espera tu aprobación:")
            ->line("**{$this->ticket->number}** — {$this->ticket->subject}")
            ->line('El solicitante no recibe el aviso de solución hasta que la apruebes. Si no está bien resuelto, devuélvelo al agente con el motivo.')
            ->action('Revisar ticket', $this->ticketUrlFor($notifiable, $this->ticket))
            ->line('Mientras esperas, el SLA del ticket no consume plazo.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title("Resolución por aprobar: {$this->ticket->number}")
            ->body("{$this->agentName()} resolvió «{$this->ticket->subject}». Apruébala o devuélvela al agente.")
            ->icon('heroicon-o-clipboard-document-check')
            ->iconColor('warning')
            ->actions([
                Action::make('review')
                    ->label('Revisar ticket')
                    ->url($this->ticketUrlFor($notifiable, $this->ticket))
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    protected function agentName(): string
    {
        return $this->submittedBy?->name ?? 'Un agente';
    }
}
