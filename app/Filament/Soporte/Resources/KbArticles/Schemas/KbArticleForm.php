<?php

namespace App\Filament\Soporte\Resources\KbArticles\Schemas;

use App\Models\KbArticle;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class KbArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // ── Aviso: borrador propuesto por la IA ──
                Section::make('💡 Sugerencia generada por la IA')
                    ->description('Se creó a partir de preguntas del chatbot que la base de conocimiento no respondía. Verifica el contenido: la IA no conoce los procedimientos internos exactos.')
                    ->schema([
                        Placeholder::make('suggestion_context_info')
                            ->hiddenLabel()
                            ->content(function (?KbArticle $record): HtmlString {
                                $context = $record?->suggestion_context ?? [];
                                $queries = collect($context['queries'] ?? [])
                                    ->map(fn ($q): string => '<li>«'.e($q).'»</li>')
                                    ->implode('');

                                return new HtmlString(
                                    (filled($context['reason'] ?? null) ? '<p><strong>Motivo:</strong> '.e($context['reason']).'</p>' : '')
                                    .($queries !== '' ? '<p class="mt-2"><strong>Preguntas de los empleados:</strong></p><ul class="ml-5 list-disc">'.$queries.'</ul>' : '')
                                );
                            }),
                    ])
                    ->collapsible()
                    ->visible(fn (?KbArticle $record): bool => (bool) $record?->is_ai_suggestion)
                    ->columnSpanFull(),

                // ── 1. Datos generales: título, slug y clasificación ──
                Section::make('Datos generales')
                    ->description('Título, enlace, departamento y estado del artículo.')
                    ->icon('heroicon-o-identification')
                    ->collapsible()
                    ->schema([
                        TextInput::make('title')
                            ->label('Título')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, TextInput $component) {
                                if ($component->getRecord() !== null) {
                                    return;
                                }

                                $component
                                    ->getContainer()
                                    ->getComponent(fn ($c) => $c instanceof TextInput && $c->getName() === 'slug')
                                    ?->state(Str::slug((string) $state));
                            })
                            ->columnSpan(1),

                        TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->maxLength(255)
                            ->unique(KbArticle::class, 'slug', ignoreRecord: true)
                            ->helperText('Identificador único en la URL. Se auto-genera desde el título.')
                            ->columnSpan(1),

                        Select::make('department_id')
                            ->label('Departamento')
                            ->relationship(
                                name: 'department',
                                titleAttribute: 'name',
                                // Filtramos el dropdown a nivel query: para agentes
                                // mostramos SOLO su departamento, para supervisores+
                                // todos los activos. El backend igual valida en
                                // mutateFormDataBeforeCreate, pero esto evita que
                                // el agente vea opciones que no puede elegir.
                                modifyQueryUsing: function ($query) {
                                    $user = auth()->user();
                                    $query->where('is_active', true);
                                    if ($user && ! static::isSupervisor() && $user->department_id) {
                                        $query->where('id', $user->department_id);
                                    }
                                },
                            )
                            ->default(fn () => auth()->user()?->department_id)
                            ->required()
                            ->searchable()
                            ->preload()
                            // El agente NO puede cambiar el depto: siempre queda
                            // fijado al suyo. Solo supervisor+ puede elegir.
                            ->disabled(fn () => ! static::isSupervisor())
                            ->dehydrated()
                            ->helperText(fn () => static::isSupervisor()
                                ? 'El artículo se asocia al departamento al que pertenece.'
                                : 'Tu departamento se asigna automáticamente.'),

                        // ── Estado: solo visible para supervisores+ ─────────
                        // Los agentes crean siempre en Borrador (se fuerza
                        // en CreateKbArticle::mutateFormDataBeforeCreate)
                        // y un supervisor debe aprobarlo pasándolo a
                        // Publicado. Al estar Publicado, queda visible
                        // en el chatbot (RagService) y en /portal.
                        Select::make('status')
                            ->label('Estado')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: 'Fase del ciclo de vida. · Borrador: en construcción, solo staff lo ve en /soporte. · Publicado: visible en el chatbot y en /portal para todos los empleados. · Archivado: ya no aplica, se conserva por histórico. Los agentes solo pueden dejarlo en Borrador; un supervisor debe Publicarlo.')
                            ->options([
                                'draft' => 'Borrador',
                                'published' => 'Publicado',
                                'archived' => 'Archivado',
                            ])
                            ->default('draft')
                            ->required()
                            ->visible(fn () => static::isSupervisor()),

                        // ── Publicado el: solo visible para supervisores+ ──
                        DateTimePicker::make('published_at')
                            ->label('Publicado el')
                            ->disabled()
                            ->dehydrated(false)
                            ->visible(fn () => static::isSupervisor())
                            ->helperText('Se asigna automáticamente al publicar.'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                // ── 2. Vista previa: cómo lo verá el usuario ──
                Section::make('Vista previa (así lo verá el usuario)')
                    ->icon('heroicon-o-eye')
                    ->collapsible()
                    ->schema([
                        Placeholder::make('body_preview')
                            ->hiddenLabel()
                            ->content(fn (Get $get): HtmlString => new HtmlString(
                                '<div class="fi-prose" style="max-width: none; padding: 1rem; border: 1px solid rgba(128,128,128,.25); border-radius: 0.5rem; background: rgba(128,128,128,.04); max-height: 32rem; overflow-y: auto;">'
                                .(filled($get('body'))
                                    ? Str::markdown((string) $get('body'), ['html_input' => 'escape', 'allow_unsafe_links' => false])
                                    : '<p class="text-gray-500">Escribe o genera el contenido para ver cómo queda.</p>')
                                .'</div>'
                            ))
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),

                // ── 3. Editor Markdown: cerrado al editar, abierto al crear ──
                Section::make('Editar el texto (Markdown)')
                    ->description('Ábrelo para cambiar el contenido. La vista previa se actualiza sola.')
                    ->icon('heroicon-o-pencil-square')
                    ->collapsible()
                    ->collapsed(fn (?KbArticle $record): bool => $record !== null)
                    ->schema([
                        MarkdownEditor::make('body')
                            ->label('Cuerpo del artículo')
                            ->required()
                            ->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'orderedList', 'codeBlock', 'blockquote', 'heading', 'undo', 'redo'])
                            ->live(debounce: 1000)
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),

                // ── Banner informativo para agentes ─────────────────────
                Section::make()
                    ->schema([
                        Placeholder::make('draft_info')
                            ->label('Aviso de borrador')
                            ->hiddenLabel()
                            ->content(new HtmlString(
                                '<div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">'
                                .'<strong>📝 Este artículo se guardará como <em>Borrador</em>.</strong><br>'
                                .'Un supervisor de tu departamento debe revisarlo y publicarlo '
                                .'para que sea visible en la base de conocimiento del asistente virtual '
                                .'y el portal del usuario.'
                                .'</div>'
                            )),
                    ])
                    ->visible(fn () => ! static::isSupervisor())
                    ->columnSpanFull(),
            ]);
    }

    /**
     * El usuario tiene permiso para elegir status / ver published_at.
     */
    protected static function isSupervisor(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte']) ?? false;
    }
}
