<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;
use App\Notifications\Concerns\BuildsFilamentDatabasePayload;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa a los aprobadores (supervisores del departamento o, si no hay,
 * administradores) que un agente entregó una tarea y espera aprobación.
 */
class TaskSubmittedNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(
        public Task $task,
        public User $submitter,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Tarea por aprobar: {$this->task->title}")
            ->greeting("Hola {$notifiable->name},")
            ->line("{$this->submitter->name} entregó la tarea **{$this->task->title}** y espera tu aprobación.");

        if (filled($this->task->completion_notes)) {
            $mail->line('Notas de cierre: '.$this->task->completion_notes);
        }

        return $mail
            ->action('Revisar tarea', $this->task->panelUrl())
            ->line('Usa "Aprobar" o "Devolver" (con el motivo) en la tarea.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title('Tarea por aprobar')
            ->body("{$this->submitter->name} entregó: {$this->task->title}")
            ->icon('heroicon-o-hand-raised')
            ->iconColor('warning')
            ->actions([
                Action::make('review')
                    ->label('Revisar')
                    ->url($this->task->panelUrl())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }
}
