<?php

namespace App\Filament\Soporte\Resources\Tasks\Actions;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Services\TaskService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Acciones del ciclo de vida de una tarea (Iniciar, Entregar, Aprobar,
 * Devolver, Cancelar). Se usan en la tabla y en la edición; cada una se
 * muestra solo a quien puede ejecutarla según TaskService.
 */
class TaskWorkflowActions
{
    public static function start(): Action
    {
        return Action::make('startTask')
            ->label('Iniciar')
            ->icon('heroicon-o-play')
            ->color('info')
            ->visible(fn (Task $record): bool => $record->status === TaskStatus::Pendiente
                && $record->assigned_to_id === auth()->id())
            ->action(function (Task $record): void {
                app(TaskService::class)->start($record, auth()->user());

                Notification::make()->title('Tarea en progreso')->success()->send();
            });
    }

    /**
     * Entregar. $beforeSubmit permite guardar antes el formulario de la
     * página (para que la evidencia recién subida cuente).
     */
    public static function submit(?Closure $beforeSubmit = null): Action
    {
        return Action::make('submitTask')
            ->label('Entregar')
            ->icon('heroicon-o-paper-airplane')
            ->color('success')
            ->visible(fn (Task $record): bool => $record->status->isOpen()
                && $record->assigned_to_id === auth()->id())
            ->modalHeading('Entregar tarea')
            ->modalDescription(fn (): string => auth()->user()?->requiresCompletionApproval()
                ? 'Quedará "por aprobar" y se notificará a tu supervisor.'
                : 'La tarea quedará completada.')
            ->modalSubmitActionLabel('Entregar')
            ->fillForm(fn (Task $record): array => ['notes' => $record->completion_notes])
            ->schema([
                Textarea::make('notes')
                    ->label('Notas de cierre')
                    ->rows(4)
                    ->maxLength(5000),
            ])
            ->action(function (Task $record, array $data, Action $action) use ($beforeSubmit): void {
                if ($beforeSubmit) {
                    $beforeSubmit();
                }

                try {
                    app(TaskService::class)->submit($record->refresh(), auth()->user(), $data['notes'] ?? null);
                } catch (ValidationException|AuthorizationException $e) {
                    Notification::make()
                        ->title('No se pudo entregar la tarea')
                        ->body($e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();
                }

                Notification::make()
                    ->title($record->status === TaskStatus::PorAprobar ? 'Tarea enviada a aprobación' : 'Tarea completada')
                    ->success()
                    ->send();
            });
    }

    public static function approve(): Action
    {
        return Action::make('approveTask')
            ->label('Aprobar')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (Task $record): bool => self::canApprove($record))
            ->requiresConfirmation()
            ->modalHeading('Aprobar tarea')
            ->modalDescription('La tarea quedará completada y se notificará al asignado.')
            ->modalSubmitActionLabel('Aprobar')
            ->action(function (Task $record): void {
                app(TaskService::class)->approve($record, auth()->user());

                Notification::make()->title('Tarea aprobada')->success()->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('rejectTask')
            ->label('Devolver')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->visible(fn (Task $record): bool => self::canApprove($record))
            ->modalHeading('Devolver tarea al asignado')
            ->modalDescription('Vuelve a quedar en progreso. El asignado recibirá el motivo.')
            ->modalSubmitActionLabel('Devolver')
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo de la devolución')
                    ->rows(4)
                    ->required()
                    ->minLength(TaskService::MIN_REASON_LENGTH)
                    ->maxLength(2000),
            ])
            ->action(function (Task $record, array $data): void {
                app(TaskService::class)->reject($record, auth()->user(), (string) $data['reason']);

                Notification::make()->title('Tarea devuelta')->warning()->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelTask')
            ->label('Cancelar tarea')
            ->icon('heroicon-o-x-circle')
            ->color('gray')
            ->visible(fn (Task $record): bool => auth()->user() !== null
                && app(TaskService::class)->canCancel(auth()->user(), $record))
            ->requiresConfirmation()
            ->modalHeading('Cancelar tarea')
            ->modalDescription('La tarea quedará cancelada y ya no se podrá trabajar.')
            ->action(function (Task $record): void {
                app(TaskService::class)->cancel($record, auth()->user());

                Notification::make()->title('Tarea cancelada')->success()->send();
            });
    }

    protected static function canApprove(Task $record): bool
    {
        $user = auth()->user();

        return $user !== null && app(TaskService::class)->canApprove($user, $record);
    }
}
