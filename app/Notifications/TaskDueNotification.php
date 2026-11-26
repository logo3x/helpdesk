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
 * Recordatorio al asignado: la tarea vence en las próximas 24 horas
 * ($overdue = false) o ya venció ($overdue = true). NotifyDueTasksJob la
 * envía una sola vez por caso.
 */
class TaskDueNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(
        public Task $task,
        public bool $overdue = false,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $due = $this->task->due_at?->translatedFormat('d M Y H:i') ?? '';

        return (new MailMessage)
            ->subject($this->overdue
                ? "Tarea vencida: {$this->task->title}"
                : "Tu tarea vence pronto: {$this->task->title}")
            ->greeting("Hola {$notifiable->name},")
            ->line($this->overdue
                ? "La tarea **{$this->task->title}** venció el {$due} y sigue abierta."
                : "La tarea **{$this->task->title}** vence el {$due}.")
            ->action('Ver tarea', $this->task->panelUrl())
            ->line('Si ya la terminaste, entrégala desde el panel.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $due = $this->task->due_at?->translatedFormat('d M Y H:i') ?? '';

        return FilamentNotification::make()
            ->title($this->overdue ? 'Tarea vencida' : 'Tarea por vencer')
            ->body("{$this->task->title} · ".($this->overdue ? "venció el {$due}" : "vence el {$due}"))
            ->icon($this->overdue ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-clock')
            ->iconColor($this->overdue ? 'danger' : 'warning')
            ->actions([
                Action::make('view')
                    ->label('Ver tarea')
                    ->url($this->task->panelUrl())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }
}
