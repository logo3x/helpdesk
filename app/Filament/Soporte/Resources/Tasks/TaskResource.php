<?php

namespace App\Filament\Soporte\Resources\Tasks;

use App\Filament\Soporte\Resources\Tasks\Pages\CreateTask;
use App\Filament\Soporte\Resources\Tasks\Pages\EditTask;
use App\Filament\Soporte\Resources\Tasks\Pages\ListTasks;
use App\Filament\Soporte\Resources\Tasks\Schemas\TaskForm;
use App\Filament\Soporte\Resources\Tasks\Tables\TasksTable;
use App\Models\Task;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Módulo Tareas libres — panel /soporte.
 *
 * Reglas de acceso (TaskPolicy + Task::scopeVisibleTo()):
 *   - super_admin/admin: ven y gestionan todas.
 *   - supervisor_soporte: crean y asignan solo a agentes/técnicos de su
 *     departamento; ven las de su departamento.
 *   - agente_soporte/tecnico_campo: solo sus tareas; actualizan avance,
 *     evidencia y notas, y las entregan.
 */
class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'Tarea';

    protected static ?string $pluralModelLabel = 'Tareas';

    protected static ?string $navigationLabel = 'Tareas';

    protected static ?int $navigationSort = 46;

    /** Badge con las tareas abiertas del usuario (o por aprobar si aprueba). */
    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        $count = Task::query()->open()->forAssignee($user)->count()
            + Task::query()->awaitingApprovalFor($user)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return TaskForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TasksTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'edit' => EditTask::route('/{record}/edit'),
        ];
    }

    /**
     * Cada rol ve solo las tareas que le corresponden
     * (Task::scopeVisibleTo()). Las eliminadas desaparecen del listado.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['assignedTo:id,name,department_id', 'department:id,name']);

        $user = auth()->user();

        return $user ? $query->visibleTo($user) : $query->whereRaw('1 = 0');
    }
}
