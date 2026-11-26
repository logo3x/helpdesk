<?php

namespace App\Filament\Soporte\Resources\ScheduledMaintenances\Actions;

use App\Models\ScheduledMaintenance;
use App\Services\MaintenanceApprovalService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;

/**
 * Acciones "Aprobar" y "Devolver" de un mantenimiento por aprobar.
 * Se usan en la tabla (por fila) y en la cabecera de la edición; solo
 * son visibles para quien puede aprobar (MaintenanceApprovalService::canApprove).
 */
class MaintenanceApprovalActions
{
    public static function approve(): Action
    {
        return Action::make('approveCompletion')
            ->label('Aprobar')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (ScheduledMaintenance $record): bool => self::canApprove($record))
            ->requiresConfirmation()
            ->modalHeading('Aprobar mantenimiento')
            ->modalDescription('El mantenimiento quedará cumplido, se agendará el siguiente ciclo y se notificará al agente.')
            ->modalSubmitActionLabel('Aprobar')
            ->action(function (ScheduledMaintenance $record): void {
                app(MaintenanceApprovalService::class)->approve($record, auth()->user());

                Notification::make()
                    ->title('Mantenimiento aprobado')
                    ->body('Se notificó al agente y se agendó el siguiente ciclo.')
                    ->success()
                    ->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('rejectCompletion')
            ->label('Devolver')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->visible(fn (ScheduledMaintenance $record): bool => self::canApprove($record))
            ->modalHeading('Devolver mantenimiento al agente')
            ->modalDescription('Vuelve a quedar pendiente. El agente recibirá el motivo para corregirlo.')
            ->modalSubmitActionLabel('Devolver')
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo de la devolución')
                    ->rows(4)
                    ->required()
                    ->minLength(MaintenanceApprovalService::MIN_REASON_LENGTH)
                    ->maxLength(2000)
                    ->helperText('Explica qué falta o qué se debe corregir.'),
            ])
            ->action(function (ScheduledMaintenance $record, array $data): void {
                app(MaintenanceApprovalService::class)->reject($record, auth()->user(), (string) $data['reason']);

                Notification::make()
                    ->title('Mantenimiento devuelto')
                    ->body('Se notificó al agente con el motivo.')
                    ->warning()
                    ->send();
            });
    }

    protected static function canApprove(ScheduledMaintenance $record): bool
    {
        $user = auth()->user();

        return $user !== null
            && app(MaintenanceApprovalService::class)->canApprove($user, $record);
    }
}
