<?php

namespace App\Filament\Resources\WorkFields\Schemas;

use App\Enums\ManagementArea;
use App\Models\Project;
use App\Models\WorkField;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class WorkFieldForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre del campo')
                    ->placeholder('Ej: PORE, SAN MARTIN')
                    ->required()
                    ->maxLength(100)
                    ->unique(WorkField::class, 'name', ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): string => trim((string) preg_replace('/\s+/', ' ', (string) $state))),

                Select::make('management_area')
                    ->label('Zona')
                    ->options(ManagementArea::options())
                    ->native(false)
                    ->required()
                    ->helperText('Los tickets de quienes trabajan en este campo se asignan a los agentes de esta zona.'),

                Select::make('project_id')
                    ->label('Proyecto / contrato')
                    ->relationship('project', 'name', fn (Builder $query) => $query->where('is_active', true)->orderBy('name'))
                    ->getOptionLabelFromRecordUsing(fn (Project $record): string => $record->label)
                    ->searchable(['code', 'name'])
                    ->preload()
                    ->native(false)
                    ->placeholder('Sin contrato')
                    ->helperText('Opcional. Se muestra en el ticket para identificar el contrato.'),

                Toggle::make('is_active')
                    ->label('Activo')
                    ->default(true)
                    ->helperText('Solo los campos activos aparecen en el perfil y al crear tickets.'),
            ]);
    }
}
