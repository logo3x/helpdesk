<?php

namespace App\Filament\Resources\WorkFields\Tables;

use App\Enums\ManagementArea;
use App\Models\WorkField;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WorkFieldsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('project:id,code,name')
                ->addSelect(['users_count' => fn ($sub) => $sub
                    ->selectRaw('count(*)')
                    ->from('users')
                    ->whereColumn('users.field', 'work_fields.name')]))
            ->columns([
                TextColumn::make('name')
                    ->label('Campo')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('management_area')
                    ->label('Zona')
                    ->badge()
                    ->formatStateUsing(fn (?ManagementArea $state): string => $state?->label() ?? 'Sin zona')
                    ->color(fn (?ManagementArea $state): string => $state ? 'info' : 'warning')
                    ->placeholder('Sin zona')
                    ->sortable(),
                TextColumn::make('project.name')
                    ->label('Contrato')
                    ->formatStateUsing(fn (WorkField $record): string => $record->project?->label ?? '—')
                    ->placeholder('—'),
                TextColumn::make('users_count')
                    ->label('Personas')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('management_area')
                    ->label('Zona')
                    ->options(ManagementArea::options()),
                TernaryFilter::make('is_active')
                    ->label('Activo'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
