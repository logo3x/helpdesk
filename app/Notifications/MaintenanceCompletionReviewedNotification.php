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
 * Avisa al agente el resultado de la revisión de su mantenimiento:
 * aprobado (queda cumplido) o devuelto (vuelve a pendiente con motivo).
 */
class MaintenanceCompletionReviewedNotification extends Notification implements ShouldQueue
{
    use BuildsFilamentDatabasePayload;
    use Queueable;

    public function __construct(
        public ScheduledMaintenance $maintenance,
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
        $mail = (new MailMessage)
            ->greeting("Hola {$notifiable->name},");

        if ($this->approved) {
            return $mail
                ->subject("Mantenimiento aprobado — {$this->assetTag()}")
                ->line("{$this->reviewer->name} aprobó el mantenimiento del activo {$this->assetTag()}. Quedó como cumplido.")
                ->action('Ver mantenimiento', $this->url());
        }

        return $mail
            ->subject("Mantenimiento devuelto — {$this->assetTag()}")
            ->line("{$this->reviewer->name} devolvió el mantenimiento del activo {$this->assetTag()}.")
            ->line('Motivo: '.$this->reason)
            ->action('Corregir mantenimiento', $this->url())
            ->line('Corrige lo indicado y vuelve a marcarlo como cumplido.');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $notification = $this->approved
            ? FilamentNotification::make()
                ->title('Mantenimiento aprobado')
                ->body("{$this->reviewer->name} aprobó el mantenimiento del activo {$this->assetTag()}.")
                ->icon('heroicon-o-check-badge')
                ->iconColor('success')
            : FilamentNotification::make()
                ->title('Mantenimiento devuelto')
                ->body("Activo {$this->assetTag()}. Motivo: {$this->reason}")
                ->icon('heroicon-o-arrow-uturn-left')
                ->iconColor('danger');

        return $notification
            ->actions([
                Action::make('view')
                    ->label('Ver mantenimiento')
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
