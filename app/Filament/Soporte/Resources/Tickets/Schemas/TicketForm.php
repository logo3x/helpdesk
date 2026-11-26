<?php

namespace App\Filament\Soporte\Resources\Tickets\Schemas;

use App\Enums\TicketImpact;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketUrgency;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketTemplate;
use App\Models\User;
use App\Services\TicketAttachmentService;
use App\Services\TicketService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class TicketForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Plantilla (opcional)')
                    ->schema([
                        Select::make('_template_id')
                            ->label('Usar plantilla')
                            ->helperText('Selecciona una plantilla para auto-llenar el formulario. Solo disponible al crear.')
                            ->options(function () {
                                $user = auth()->user();
                                $query = TicketTemplate::query()->where('is_active', true);

                                if ($user && ! $user->hasAnyRole(['super_admin', 'admin']) && $user->department_id) {
                                    $query->whereHas('category', fn ($q) => $q->where('department_id', $user->department_id));
                                }

                                return $query->orderBy('sort_order')->pluck('name', 'id')->all();
                            })
                            ->dehydrated(false)
                            ->live()
                            ->searchable()
                            ->placeholder('— Sin plantilla —')
                            ->afterStateUpdated(function ($state, Set $set): void {
                                if (! $state) {
                                    return;
                                }

                                $template = TicketTemplate::find($state);
                                if (! $template) {
                                    return;
                                }

                                $set('subject', $template->subject);
                                $set('description', $template->description);
                                $category = $template->category;
                                if ($category) {
                                    $set('category_id', $category->id);
                                    $set('department_id', $category->department_id);
                                }
                                // El modelo TicketTemplate puede tener
                                // impact/urgency como string crudo o ya
                                // casteado al enum, dependiendo de cómo
                                // se haya hidratado. Normalizamos a enum.
                                $impactEnum = $template->impact instanceof TicketImpact
                                    ? $template->impact
                                    : ($template->impact ? TicketImpact::from($template->impact) : null);
                                $urgencyEnum = $template->urgency instanceof TicketUrgency
                                    ? $template->urgency
                                    : ($template->urgency ? TicketUrgency::from($template->urgency) : null);

                                if ($impactEnum) {
                                    $set('impact', $impactEnum->value);
                                }
                                if ($urgencyEnum) {
                                    $set('urgency', $urgencyEnum->value);
                                }
                                if ($impactEnum && $urgencyEnum) {
                                    $set('priority', TicketPriority::fromMatrix($impactEnum, $urgencyEnum)->value);
                                }
                            }),
                    ])
                    ->visible(fn (string $operation) => $operation === 'create'),

                Section::make('Identificación')
                    ->schema([
                        TextInput::make('number')
                            ->label('Número')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Identificador único del ticket. Formato TK-YYYY-NNNNN. Se asigna automáticamente al guardar y reinicia el contador cada año.')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('TK-YYYY-NNNNN (se asigna al guardar)'),

                        TextInput::make('subject')
                            ->label('Asunto')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Un resumen corto del problema, idealmente entre 5 y 100 caracteres. Ej: "No puedo enviar correos externos".')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        MarkdownEditor::make('description')
                            ->label('Descripción')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Explica el problema con detalle: cuándo empezó, qué estabas haciendo, qué mensaje de error viste y qué has intentado. Admite formato Markdown (negritas, listas, etc.).')
                            ->required()
                            ->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'orderedList', 'codeBlock', 'blockquote', 'heading', 'undo', 'redo'])
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    // "Identificación" contiene asunto y descripción —
                    // el contenido principal del ticket. La dejamos
                    // expandida en view para que el agente lea el
                    // problema sin tener que abrir secciones; las
                    // otras (Clasificación, Partes, Adjuntos) sí
                    // arrancan colapsadas porque son metadata.
                    ->collapsible(),

                Section::make('Clasificación')
                    ->schema([
                        Select::make('impact')
                            ->label('Impacto')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Alcance del problema: Bajo (solo al solicitante), Medio (al equipo o área), Alto (a toda la empresa u operación crítica).')
                            ->options(TicketImpact::class)
                            ->default(TicketImpact::Medio)
                            ->live()
                            ->required()
                            ->afterStateUpdated(self::recomputePriority(...)),

                        Select::make('urgency')
                            ->label('Urgencia')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Qué tan rápido se necesita solución: Baja (puede esperar unos días), Media (hoy o mañana), Alta (bloquea el trabajo ahora y no hay alternativa).')
                            ->options(TicketUrgency::class)
                            ->default(TicketUrgency::Media)
                            ->live()
                            ->required()
                            ->afterStateUpdated(self::recomputePriority(...)),

                        Select::make('priority')
                            ->label('Prioridad (matriz)')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Calculada automáticamente desde Impacto × Urgencia según la matriz ITIL. Determina el SLA aplicable al ticket.')
                            ->options(TicketPriority::class)
                            ->default(TicketPriority::Media)
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Se calcula desde impacto × urgencia.'),

                        Select::make('status')
                            ->label('Estado')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Ciclo de vida: Nuevo → Asignado → En progreso ⇄ Pendiente cliente (SLA en pausa) → Resuelto → Cerrado. Si el solicitante no está conforme, pasa a Reabierto. Los tickets nuevos siempre inician en Nuevo.')
                            ->options(TicketStatus::class)
                            ->default(TicketStatus::Nuevo)
                            ->required()
                            ->disableOptionWhen(fn (string $value, ?Ticket $record): bool => self::isStatusOptionLocked($value, $record))
                            ->disabled(fn (string $operation, ?Ticket $record): bool => $operation === 'create'
                                || $record?->status === TicketStatus::PorAprobar)
                            ->helperText(fn (?Ticket $record): ?string => $record?->status === TicketStatus::PorAprobar
                                ? 'La resolución espera la aprobación del coordinador: usa "Aprobar resolución" o "Devolver al agente".'
                                : null),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(fn (string $operation) => $operation === 'view'),

                Section::make('Partes y asignación')
                    ->schema([
                        Select::make('requester_id')
                            ->label('Solicitante')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'La persona que reporta el problema. Es quien recibe las notificaciones de avance y la encuesta de satisfacción al cerrar.')
                            ->relationship('requester', 'name')
                            ->searchable(['name', 'email'])
                            ->preload()
                            ->required(),

                        Select::make('assigned_to_id')
                            ->label('Asignado a')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Agente responsable de resolver el ticket. Puede dejarse vacío inicialmente; el supervisor puede asignarlo después.')
                            ->options(fn () => User::query()
                                ->whereHas('roles', fn ($q) => $q->whereIn('name', [
                                    'super_admin', 'admin', 'supervisor_soporte', 'agente_soporte', 'tecnico_campo',
                                ]))
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->placeholder('Sin asignar'),

                        Select::make('department_id')
                            ->label('Departamento')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Área responsable del ticket (TI, RRHH, Compras...). Determina el SLA aplicable y el grupo de soporte que atiende.')
                            ->relationship('department', 'name')
                            ->searchable()
                            ->preload(),

                        Select::make('category_id')
                            ->label('Categoría')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Tipo específico de solicitud dentro del departamento (ej: Hardware, Correo y Teams, Nómina). Las opciones cambian según el departamento seleccionado.')
                            ->options(fn (Get $get): array => Category::query()
                                ->when($get('department_id'), fn ($q, $dep) => $q->where('department_id', $dep))
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->live(),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed(fn (string $operation) => $operation === 'view'),

                Section::make('Adjuntos')
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('attachments')
                            ->label('Archivos adjuntos')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Imágenes, PDFs, Word, Excel, CSV, ZIP o RAR. Capturas de pantalla y logs ayudan mucho a diagnosticar el problema. Máximo 10 archivos, 10 MB cada uno.')
                            ->collection('attachments')
                            ->multiple()
                            ->maxFiles(10)
                            ->maxSize(10240)
                            ->acceptedFileTypes(TicketAttachmentService::ACCEPTED_MIME_TYPES)
                            ->columnSpanFull(),
                    ])
                    ->collapsible()
                    ->collapsed(fn (string $operation) => $operation === 'view'),

                Section::make('Tiempos')
                    ->schema([
                        DateTimePicker::make('first_responded_at')->label('Primera respuesta'),
                        DateTimePicker::make('resolved_at')->label('Resuelto en'),
                        DateTimePicker::make('closed_at')->label('Cerrado en'),
                        DateTimePicker::make('reopened_at')->label('Reabierto en'),
                    ])
                    ->columns(2)
                    ->collapsible()
                    ->collapsed()
                    ->hiddenOn('create'),

                Hidden::make('requester_id')->dehydrated(false),
            ]);
    }

    /**
     * Keep the "priority" field in sync with impact × urgency.
     */
    /**
     * El estado "Por aprobar" solo se alcanza con el botón Resolver, y quien
     * requiere aprobación no puede marcar Resuelto/Cerrado desde el
     * formulario (se saltaría al coordinador). El estado actual del ticket
     * nunca se bloquea para que el formulario se pueda guardar.
     */
    protected static function isStatusOptionLocked(string $value, ?Ticket $record): bool
    {
        if ($record?->status?->value === $value) {
            return false;
        }

        if ($value === TicketStatus::PorAprobar->value) {
            return true;
        }

        $user = auth()->user();

        return $user instanceof User
            && in_array($value, [TicketStatus::Resuelto->value, TicketStatus::Cerrado->value], true)
            && app(TicketService::class)->requiresResolutionApproval($user);
    }

    protected static function recomputePriority(Get $get, Set $set): void
    {
        $impact = $get('impact');
        $urgency = $get('urgency');

        if (blank($impact) || blank($urgency)) {
            return;
        }

        $set('priority', TicketPriority::fromMatrix(
            $impact instanceof TicketImpact ? $impact : TicketImpact::from($impact),
            $urgency instanceof TicketUrgency ? $urgency : TicketUrgency::from($urgency),
        )->value);
    }
}
