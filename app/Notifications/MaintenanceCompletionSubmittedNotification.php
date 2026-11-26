<?php

namespace App\Notifications;

use App\Models\ScheduledMaintenance;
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
 * administradores) que un agente marcó un mantenimiento como cumplido y
 * espera su aprobación.
 */
class MaintenanceCompletionSubmittedNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(
        public ScheduledMaintenance $maintenance,
        public User $submitter,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Mantenimiento por aprobar — {$this->assetTag()}")
            ->greeting("Hola {$notifiable->name},")
            ->line("{$this->submitter->name} marcó como cumplido el mantenimiento del activo {$this->assetTag()} y adjuntó la evidencia.")
            ->line('Fecha programada: '.$this->maintenance->scheduled_at->translatedFormat('d M Y'))
            ->action('Revisar mantenimiento', $this->url())
            ->line('Revisa la evidencia y usa "Aprobar" o "Devolver" (con el motivo) en el mantenimiento.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title('Mantenimiento por aprobar')
            ->body("{$this->submitter->name} marcó como cumplido el activo {$this->assetTag()}.")
            ->icon('heroicon-o-hand-raised')
            ->iconColor('warning')
            ->actions([
                Action::make('review')
                    ->label('Revisar')
                    ->url($this->url())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage();
    }

    protected function assetTag(): string
    {
        $asset = $this->maintenance->asset;

        return $asset?->asset_tag ?: 'Activo #'.$this->maintenance->asset_id;
    }

    protected function url(): string
    {
        return url("/soporte/scheduled-maintenances/{$this->maintenance->id}/edit");
    }
}
