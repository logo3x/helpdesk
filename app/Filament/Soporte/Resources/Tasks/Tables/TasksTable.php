<?php

namespace App\Filament\Soporte\Resources\Tasks\Tables;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Filament\Soporte\Resources\Tasks\Actions\TaskWorkflowActions;
use App\Models\Task;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TasksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Título')
                    ->searchable()
                    ->sortable()
                    ->limit(60)
                    ->description(fn (Task $r): ?string => $r->department?->name),

                TextColumn::make('assignedTo.name')
                    ->label('Asignado')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('priority')
                    ->label('Prioridad')
                    ->badge()
                    ->sortable(),

                TextColumn::make('due_at')
                    ->label('Vence')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->placeholder('—')
                    ->description(fn (Task $r): ?string => match (true) {
                        $r->isOverdue() => 'Vencida '.$r->due_at->diffForHumans(),
                        $r->isDueSoon() => 'Vence '.$r->due_at->diffForHumans(),
                        default => null,
                    })
                    ->color(fn (Task $r): ?string => match (true) {
                        $r->isOverdue() => 'danger',
                        $r->isDueSoon() => 'warning',
                        default => null,
                    }),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->sortable(),

                TextColumn::make('progress_percent')
                    ->label('Avance')
                    ->formatStateUsing(fn ($state): string => ((int) $state).'%')
                    ->sortable(),

                TextColumn::make('createdBy.name')
                    ->label('Creada por')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('completed_at')
                    ->label('Completada')
                    ->dateTime('d M Y H:i')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(TaskStatus::class),

                SelectFilter::make('priority')
                    ->label('Prioridad')
                    ->options(TicketPriority::class),

                SelectFilter::make('assigned_to_id')
                    ->label('Asignado')
                    ->relationship('assignedTo', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte']) ?? false),

                Filter::make('overdue')
                    ->label('Vencidas')
                    ->query(fn (Builder $q) => $q->overdue())
                    ->toggle(),

                Filter::make('due_soon')
                    ->label('Vencen en 48 h')
                    ->query(fn (Builder $q) => $q->dueSoon())
                    ->toggle(),
            ])
            ->defaultSort('due_at', 'asc')
            ->recordActions([
                TaskWorkflowActions::approve()->button(),
                TaskWorkflowActions::reject()->button(),
                EditAction::make()
                    ->label('Abrir')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->button(),
            ]);
    }
}
