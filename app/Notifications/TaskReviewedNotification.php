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
 * Avisa al asignado el resultado de la revisión de su tarea: aprobada
 * (queda completada) o devuelta con el motivo (vuelve a "en progreso").
 */
class TaskReviewedNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(
        public Task $task,
        public User $reviewer,
        public bool $approved,
        public ?string $reason = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting("Hola {$notifiable->name},");

        if ($this->approved) {
            return $mail
                ->subject("Tarea aprobada: {$this->task->title}")
                ->line("{$this->reviewer->name} aprobó tu tarea **{$this->task->title}**. Quedó completada.")
                ->action('Ver tarea', $this->task->panelUrl());
        }

        return $mail
            ->subject("Tarea devuelta: {$this->task->title}")
            ->line("{$this->reviewer->name} devolvió tu tarea **{$this->task->title}**.")
            ->line('Motivo: '.$this->reason)
            ->action('Corregir tarea', $this->task->panelUrl())
            ->line('Corrige lo indicado y vuelve a entregarla.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $notification = $this->approved
            ? FilamentNotification::make()
                ->title('Tarea aprobada')
                ->body("{$this->reviewer->name} aprobó: {$this->task->title}")
                ->icon('heroicon-o-check-badge')
                ->iconColor('success')
            : FilamentNotification::make()
                ->title('Tarea devuelta')
                ->body("{$this->task->title}. Motivo: {$this->reason}")
                ->icon('heroicon-o-arrow-uturn-left')
                ->iconColor('danger');

        return $notification
            ->actions([
                Action::make('view')
                    ->label('Ver tarea')
                    ->url($this->task->panelUrl())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }
}
