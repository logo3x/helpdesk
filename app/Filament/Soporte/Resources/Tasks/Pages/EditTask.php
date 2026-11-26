<?php

namespace App\Filament\Soporte\Resources\Tasks\Pages;

use App\Enums\TaskStatus;
use App\Filament\Soporte\Resources\Tasks\Actions\TaskWorkflowActions;
use App\Filament\Soporte\Resources\Tasks\TaskResource;
use App\Services\TaskService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTask extends EditRecord
{
    protected static string $resource = TaskResource::class;

    /** Asignado antes de guardar, para notificar si se reasigna. */
    protected ?int $originalAssigneeId = null;

    /**
     * Si el asignado reporta avance sobre una tarea pendiente, pasa a
     * "en progreso" automáticamente.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->record->status === TaskStatus::Pendiente && (int) ($data['progress_percent'] ?? 0) > 0) {
            $data['status'] = TaskStatus::EnProgreso->value;
        }

        return $data;
    }

    protected function beforeSave(): void
    {
        $this->originalAssigneeId = $this->record->getOriginal('assigned_to_id');
    }

    protected function afterSave(): void
    {
        if ($this->record->assigned_to_id && $this->originalAssigneeId !== $this->record->assigned_to_id) {
            app(TaskService::class)->notifyAssignee($this->record);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            TaskWorkflowActions::start()
                ->after(fn () => $this->refreshFormData(['progress_percent'])),
            TaskWorkflowActions::submit(fn () => $this->save(shouldRedirect: false, shouldSendSavedNotification: false))
                ->after(fn () => $this->refreshFormData(['progress_percent', 'completion_notes'])),
            TaskWorkflowActions::approve(),
            TaskWorkflowActions::reject(),
            TaskWorkflowActions::cancel(),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
