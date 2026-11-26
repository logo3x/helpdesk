<?php

namespace App\Filament\Soporte\Resources\Tasks\Pages;

use App\Filament\Soporte\Resources\Tasks\TaskResource;
use App\Services\TaskService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTask extends CreateRecord
{
    protected static string $resource = TaskResource::class;

    /**
     * Crea la tarea vía TaskService: valida que el creador pueda asignar
     * a esa persona, fija el creador/departamento y notifica al asignado.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(TaskService::class)->create($data, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
