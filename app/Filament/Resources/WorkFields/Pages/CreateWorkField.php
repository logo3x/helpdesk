<?php

namespace App\Filament\Resources\WorkFields\Pages;

use App\Filament\Resources\WorkFields\WorkFieldResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWorkField extends CreateRecord
{
    protected static string $resource = WorkFieldResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
