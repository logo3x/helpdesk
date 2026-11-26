<?php

namespace App\Notifications;

use App\Models\Task;
use App\Notifications\Concerns\BuildsFilamentDatabasePayload;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avisa al agente/técnico que se le asignó (o reasignó) una tarea.
 */
class TaskAssignedNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(public Task $task) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Nueva tarea asignada: {$this->task->title}")
            ->greeting("Hola {$notifiable->name},")
            ->line(($this->task->createdBy?->name ?? 'Tu supervisor')." te asignó la tarea **{$this->task->title}**.")
            ->line('Prioridad: '.$this->task->priority->getLabel());

        if ($this->task->due_at) {
            $mail->line('Vence: '.$this->task->due_at->translatedFormat('d M Y H:i'));
        }

        if ($this->task->requires_evidence) {
            $mail->line('Esta tarea exige adjuntar evidencia al entregarla.');
        }

        return $mail->action('Ver tarea', $this->task->panelUrl());
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title('Nueva tarea asignada')
            ->body($this->task->title.($this->task->due_at ? ' · vence '.$this->task->due_at->translatedFormat('d M Y H:i') : ''))
            ->icon('heroicon-o-clipboard-document-check')
            ->iconColor('info')
            ->actions([
                Action::make('view')
                    ->label('Ver tarea')
                    ->url($this->task->panelUrl())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }
}
