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
 * Avisa al agente que el coordinador revisó la resolución que entregó:
 * aprobada (el ticket pasa a Resuelto y se avisa al solicitante) o
 * devuelta (el ticket vuelve a En progreso, con el motivo).
 */
class TicketResolutionReviewedNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(
        public Ticket $ticket,
        public bool $approved,
        public ?User $reviewer = null,
        public ?string $reason = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return $this->approved ? ['database'] : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("[{$this->ticket->number}] {$this->title()}")
            ->greeting("Hola {$notifiable->name},")
            ->line("{$this->reviewerName()} {$this->verb()} la resolución del ticket:")
            ->line("**{$this->ticket->number}** — {$this->ticket->subject}");

        if (! $this->approved && filled($this->reason)) {
            $mail->line('Motivo: '.$this->reason);
        }

        return $mail->action('Ver ticket', $this->ticketUrlFor($notifiable, $this->ticket));
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $body = $this->approved
            ? "{$this->reviewerName()} aprobó tu resolución y se avisó al solicitante."
            : "{$this->reviewerName()} devolvió el ticket a En progreso. Motivo: {$this->reason}";

        return FilamentNotification::make()
            ->title("{$this->title()}: {$this->ticket->number}")
            ->body($body)
            ->icon($this->approved ? 'heroicon-o-check-badge' : 'heroicon-o-arrow-uturn-left')
            ->iconColor($this->approved ? 'success' : 'danger')
            ->actions([
                Action::make('view')
                    ->label('Ver ticket')
                    ->url($this->ticketUrlFor($notifiable, $this->ticket))
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    protected function title(): string
    {
        return $this->approved ? 'Resolución aprobada' : 'Resolución devuelta';
    }

    protected function verb(): string
    {
        return $this->approved ? 'aprobó' : 'devolvió';
    }

    protected function reviewerName(): string
    {
        return $this->reviewer?->name ?? 'Tu coordinador';
    }
}
