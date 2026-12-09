<?php

namespace App\Filament\Resources\WorkFields;

use App\Filament\Resources\WorkFields\Pages\CreateWorkField;
use App\Filament\Resources\WorkFields\Pages\EditWorkField;
use App\Filament\Resources\WorkFields\Pages\ListWorkFields;
use App\Filament\Resources\WorkFields\Schemas\WorkFieldForm;
use App\Filament\Resources\WorkFields\Tables\WorkFieldsTable;
use App\Models\WorkField;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Catálogo de campos de operación con su zona y contrato. Alimenta el
 * campo del perfil de los usuarios y la zona/campo de los tickets.
 */
class WorkFieldResource extends Resource
{
    protected static ?string $model = WorkField::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $modelLabel = 'campo';

    protected static ?string $pluralModelLabel = 'Campos';

    protected static string|\UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?int $navigationSort = 31;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return WorkFieldForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WorkFieldsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkFields::route('/'),
            'create' => CreateWorkField::route('/create'),
            'edit' => EditWorkField::route('/{record}/edit'),
        ];
    }
}
