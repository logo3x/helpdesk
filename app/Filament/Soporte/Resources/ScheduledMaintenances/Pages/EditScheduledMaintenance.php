<?php

namespace App\Filament\Soporte\Resources\ScheduledMaintenances\Pages;

use App\Enums\MaintenanceStatus;
use App\Filament\Soporte\Resources\ScheduledMaintenances\Actions\MaintenanceApprovalActions;
use App\Filament\Soporte\Resources\ScheduledMaintenances\ScheduledMaintenanceResource;
use App\Models\ScheduledMaintenance;
use App\Models\User;
use App\Notifications\ScheduledMaintenanceAssignedNotification;
use App\Services\MaintenanceApprovalService;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Resources\Pages\EditRecord;

class EditScheduledMaintenance extends EditRecord
{
    protected static string $resource = ScheduledMaintenanceResource::class;

    /**
     * Si el supervisor cambia el agente asignado, se notifica al nuevo.
     * Guardamos el original antes del save para comparar.
     */
    protected ?int $originalAgentId = null;

    /**
     * True cuando quien guarda requiere aprobación y marcó "cumplido":
     * en vez de cerrar, el mantenimiento queda "por aprobar".
     */
    protected bool $submittedForApproval = false;

    /**
     * Si un agente/técnico (sin rol aprobador) marca "cumplido", el
     * estado se guarda como "por aprobar" y NO se cierra el ciclo (el
     * observer no genera el siguiente hasta que se apruebe).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $user = auth()->user();
        $newStatus = $data['status'] ?? null;
        $newStatus = $newStatus instanceof MaintenanceStatus ? $newStatus->value : $newStatus;

        if ($user
            && $newStatus === MaintenanceStatus::Cumplido->value
            && $this->record->status?->isOpen()
            && app(MaintenanceApprovalService::class)->requiresApproval($user)) {
            $data['status'] = MaintenanceStatus::PorAprobar->value;
            $data['progress_percent'] = 100;
            $this->submittedForApproval = true;
        }

        return $data;
    }

    protected function beforeSave(): void
    {
        $this->originalAgentId = $this->record->getOriginal('agent_id');
    }

    protected function afterSave(): void
    {
        if ($this->submittedForApproval) {
            app(MaintenanceApprovalService::class)->submit($this->record, auth()->user());

            FilamentNotification::make()
                ->title('Enviado a aprobación')
                ->body('Tu supervisor revisará la evidencia. Te avisaremos cuando lo apruebe o si lo devuelve.')
                ->info()
                ->send();
        }

        $newAgentId = $this->record->agent_id;
        if ($newAgentId && $this->originalAgentId !== $newAgentId) {
            $agent = User::find($newAgentId);
            $agent?->notify(new ScheduledMaintenanceAssignedNotification($this->record));

            $this->record->forceFill(['notified_agent_at' => now()])->save();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            MaintenanceApprovalActions::approve()
                ->after(fn () => $this->refreshFormData(['status', 'progress_percent'])),
            MaintenanceApprovalActions::reject()
                ->after(fn () => $this->refreshFormData(['status'])),
            DeleteAction::make()
                ->visible(fn () => auth()->user()?->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte']))
                ->using(function ($record): void {
                    // Desvincular hijos primero para no violar el FK.
                    ScheduledMaintenance::where('parent_id', $record->id)
                        ->update(['parent_id' => null]);
                    $record->delete();
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
