<?php

namespace App\Filament\Soporte\Resources\Tasks\Schemas;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskService;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Formulario de Tareas libres.
 *
 * - Sección "Tarea" (título, descripción, asignado, prioridad, fecha
 *   límite, evidencia obligatoria): la editan supervisores y admins.
 * - Sección "Avance" (solo edición): el asignado actualiza el porcentaje,
 *   las notas de cierre y la evidencia mientras la tarea esté abierta.
 */
class TaskForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Tarea')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->columns(3)
                    ->columnSpanFull()
                    ->disabled(fn (?Task $record): bool => ! self::canManage($record))
                    ->schema([
                        TextInput::make('title')
                            ->label('Título')
                            ->required()
                            ->maxLength(180)
                            ->columnSpanFull(),

                        MarkdownEditor::make('description')
                            ->label('Descripción')
                            ->helperText('Qué hay que hacer, alcance y criterios para darla por terminada.')
                            ->maxLength(10000)
                            ->columnSpanFull(),

                        Select::make('assigned_to_id')
                            ->label('Asignado a')
                            ->options(fn (): array => self::assignableUsersQuery(auth()->user())
                                ->get()
                                ->mapWithKeys(fn (User $u) => [$u->id => $u->name.($u->email ? " · {$u->email}" : '')])
                                ->all())
                            ->getOptionLabelUsing(fn (mixed $value): ?string => User::find($value)?->name)
                            ->searchable()
                            ->preload()
                            ->required()
                            ->rule(fn (?Task $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if ($record && (int) $record->assigned_to_id === (int) $value) {
                                    return;
                                }

                                $creator = auth()->user();
                                $assignee = User::find($value);

                                if (! $creator || ! $assignee || ! app(TaskService::class)->canAssign($creator, $assignee)) {
                                    $fail('Solo puedes asignar tareas a agentes o técnicos activos de tu departamento.');
                                }
                            })
                            ->helperText('Agentes y técnicos activos. Recibirá una notificación.'),

                        Select::make('priority')
                            ->label('Prioridad')
                            ->options(TicketPriority::class)
                            ->default(TicketPriority::Media->value)
                            ->required()
                            ->native(false),

                        DateTimePicker::make('due_at')
                            ->label('Fecha límite')
                            ->required()
                            ->native(false)
                            ->seconds(false)
                            ->displayFormat('d/m/Y H:i')
                            ->minDate(fn (string $operation) => $operation === 'create' ? now()->startOfDay() : null),

                        Toggle::make('requires_evidence')
                            ->label('Exigir evidencia al entregar')
                            ->helperText('El asignado deberá adjuntar al menos un archivo (foto, acta o PDF).')
                            ->default(false)
                            ->columnSpanFull(),
                    ]),

                Section::make('Avance')
                    ->icon('heroicon-o-chart-bar')
                    ->columns(2)
                    ->columnSpanFull()
                    ->visible(fn (string $operation) => $operation === 'edit')
                    ->schema([
                        Placeholder::make('rejection_notice')
                            ->hiddenLabel()
                            ->columnSpanFull()
                            ->visible(fn (?Task $record): bool => $record?->wasReturned() ?? false)
                            ->content(fn (?Task $record): HtmlString => new HtmlString(sprintf(
                                '<div class="rounded-lg border border-danger-300 bg-danger-50 p-3 text-sm text-danger-800 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-200">'
                                .'<div class="font-semibold">Tarea devuelta el %s</div>'
                                .'<div class="mt-1"><b>Motivo:</b> %s</div>'
                                .'<div class="mt-1 text-xs opacity-80">Corrige lo indicado y vuelve a entregarla.</div>'
                                .'</div>',
                                e($record?->rejected_at?->translatedFormat('d M Y H:i') ?? ''),
                                nl2br(e((string) $record?->rejection_reason)),
                            ))),

                        Placeholder::make('status_display')
                            ->label('Estado')
                            ->content(fn (?Task $record): HtmlString => new HtmlString(sprintf(
                                '<span class="font-semibold">%s</span>%s',
                                e($record?->status?->getLabel() ?? '—'),
                                $record?->status === TaskStatus::PorAprobar && $record->submitted_at
                                    ? ' <span class="text-sm text-gray-500">· entregada el '.e($record->submitted_at->translatedFormat('d M Y H:i')).'</span>'
                                    : '',
                            ))),

                        Select::make('progress_percent')
                            ->label('Porcentaje de avance')
                            ->options(collect(range(0, 100, 10))
                                ->mapWithKeys(fn (int $v) => [$v => "{$v}%"])
                                ->all())
                            ->native(false)
                            ->disabled(fn (?Task $record): bool => ! self::canWork($record)),

                        Textarea::make('completion_notes')
                            ->label('Notas de avance / cierre')
                            ->rows(4)
                            ->maxLength(5000)
                            ->columnSpanFull()
                            ->disabled(fn (?Task $record): bool => ! self::canWork($record)),

                        SpatieMediaLibraryFileUpload::make('evidence')
                            ->label('Evidencia')
                            ->collection('evidence')
                            ->multiple()
                            ->maxFiles(10)
                            ->maxSize(10240)
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                            ->downloadable()
                            ->openable()
                            ->preserveFilenames()
                            ->helperText(fn (?Task $record): string => $record?->requires_evidence
                                ? 'Obligatoria para entregar esta tarea. Fotos, actas o PDF (hasta 10 archivos de 10 MB).'
                                : 'Opcional. Fotos, actas o PDF (hasta 10 archivos de 10 MB).')
                            ->disabled(fn (?Task $record): bool => ! self::canWork($record))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Agentes y técnicos activos a los que $creator puede asignar:
     * admin a todos; supervisor solo a los de su departamento.
     *
     * @return Builder<User>
     */
    public static function assignableUsersQuery(?User $creator): Builder
    {
        return User::query()
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('name', TaskService::ASSIGNABLE_ROLES))
            ->where(fn (Builder $q) => $q
                ->whereNull('employment_status')
                ->orWhere('employment_status', '!=', 'terminated'))
            ->when(
                ! $creator?->hasAnyRole(['super_admin', 'admin']),
                fn (Builder $q) => $q->where('department_id', $creator?->department_id ?? 0),
            )
            ->orderBy('name');
    }

    /** ¿El usuario actual gestiona (crea/reasigna) la tarea? */
    protected static function canManage(?Task $record): bool
    {
        $user = auth()->user();

        if (! $user?->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte'])) {
            return false;
        }

        return $record === null || ! $record->status->isFinal();
    }

    /** ¿El usuario actual puede actualizar el avance (tarea abierta y suya o gestionable)? */
    protected static function canWork(?Task $record): bool
    {
        if (! $record || ! $record->status->isOpen()) {
            return false;
        }

        $user = auth()->user();

        return $user !== null
            && ($record->assigned_to_id === $user->id || self::canManage($record));
    }
}
