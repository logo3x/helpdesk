<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\ManagementArea;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkField;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos del usuario')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('email')
                            ->label('Correo electrónico')
                            ->email()
                            ->required()
                            ->unique(User::class, 'email', ignoreRecord: true)
                            ->maxLength(255),

                        TextInput::make('password')
                            ->label('Contraseña')
                            ->password()
                            ->revealable()
                            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->required(fn (string $operation) => $operation === 'create')
                            ->minLength(8)
                            ->helperText('En edición, dejar vacío para mantener la contraseña actual.'),
                    ])
                    ->columns(2),

                Section::make('Rol y departamento')
                    ->schema([
                        Select::make('roles')
                            ->label('Rol')
                            ->options(fn (): array => User::roleOptions())
                            ->required()
                            ->live()
                            // dehydrated:false porque NO queremos que Filament
                            // intente persistir 'roles' como columna del User.
                            // El sync real se hace en afterSave del page.
                            ->dehydrated(false)
                            ->afterStateHydrated(function ($component, $record) {
                                if ($record) {
                                    $component->state($record->roles->first()?->name);
                                }
                            })
                            ->helperText('Define qué panel puede acceder el usuario.'),

                        Select::make('department_id')
                            ->label('Departamento')
                            ->relationship('department', 'name')
                            ->searchable()
                            ->preload()
                            ->required(fn (Get $get) => in_array($get('roles'), ['supervisor_soporte', 'agente_soporte', 'tecnico_campo']))
                            ->visible(fn (Get $get) => in_array($get('roles'), ['supervisor_soporte', 'agente_soporte', 'tecnico_campo', 'usuario_final', 'editor_kb']))
                            ->helperText('Obligatorio para agentes, supervisores y técnicos de campo: define qué tickets pueden ver.'),
                    ])
                    ->columns(2),

                static::workSection(),

                Section::make('Integración Kactus')
                    ->description('Datos sincronizados desde el sistema de nómina. Solo lectura — se actualizan automáticamente.')
                    ->icon('heroicon-o-arrow-path')
                    ->collapsed()
                    ->visible(fn ($record) => $record && $record->kactus_employee_id)
                    ->schema([
                        TextInput::make('kactus_employee_id')
                            ->label('ID en Kactus')
                            ->disabled(),
                        TextInput::make('employment_status')
                            ->label('Estado laboral')
                            ->disabled()
                            ->formatStateUsing(fn (?string $state) => match ($state) {
                                'active' => 'Activo',
                                'terminated' => 'Retirado',
                                'on_leave' => 'En licencia',
                                default => $state ?? '—',
                            }),
                        Placeholder::make('hired_at')
                            ->label('Fecha de ingreso')
                            ->content(fn ($record) => $record?->hired_at?->translatedFormat('d M Y') ?? '—'),
                        Placeholder::make('terminated_at')
                            ->label('Fecha de retiro')
                            ->content(fn ($record) => $record?->terminated_at?->translatedFormat('d M Y') ?? '—'),
                        Placeholder::make('kactus_synced_at')
                            ->label('Última sincronización')
                            ->content(fn ($record) => $record?->kactus_synced_at?->diffForHumans() ?? 'Nunca'),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * Datos laborales (cédula, cargo, gerencia...). Compartido con el form
     * de usuarios de /soporte: la cédula y el cargo se usan en las actas
     * de entrega de activos.
     */
    public static function workSection(): Section
    {
        return Section::make('Datos laborales')
            ->description('Información de ubicación y cargo para auto-completar activos.')
            ->icon('heroicon-o-building-office')
            ->collapsed()
            ->schema([
                TextInput::make('identification')
                    ->label('Cédula / Identificación')
                    ->maxLength(30),

                TextInput::make('position')
                    ->label('Cargo')
                    ->maxLength(150),

                TextInput::make('phone')
                    ->label('Teléfono')
                    ->tel()
                    ->maxLength(30),

                Select::make('management_area')
                    ->label('Gerencia / Zona')
                    ->options(ManagementArea::options())
                    ->native(false)
                    ->searchable()
                    ->live()
                    ->placeholder('Selecciona una gerencia'),

                Select::make('project_id')
                    ->label('Contrato')
                    ->relationship('project', 'name', fn (Builder $query) => $query->where('is_active', true)->orderBy('name'))
                    ->getOptionLabelFromRecordUsing(fn (Project $record): string => $record->label)
                    ->searchable(['code', 'name'])
                    ->preload()
                    ->native(false)
                    ->placeholder('Selecciona un contrato')
                    ->helperText('Contrato en el que trabaja. Sus tickets van a los agentes de ese contrato.'),

                Select::make('field')
                    ->label('Campo')
                    ->options(function (Get $get, ?string $state): array {
                        $options = WorkField::options($get('management_area') ?: null);

                        return filled($state) && ! array_key_exists($state, $options)
                            ? [$state => $state] + $options
                            : $options;
                    })
                    ->native(false)
                    ->searchable()
                    ->placeholder('Selecciona un campo')
                    ->helperText('Lista de campos en Configuración → Campos.'),

                TextInput::make('location_zone')
                    ->label('Ubicación')
                    ->placeholder('Ej: Bodega central, Piso 3')
                    ->maxLength(100),

                Select::make('attendedProjects')
                    ->label('Contratos que atiende')
                    ->relationship('attendedProjects', 'name', fn (Builder $query) => $query->where('is_active', true)->orderBy('name'))
                    ->getOptionLabelFromRecordUsing(fn (Project $record): string => $record->label)
                    ->multiple()
                    ->searchable(['code', 'name'])
                    ->preload()
                    ->native(false)
                    ->columnSpanFull()
                    ->helperText('Solo para agentes: los tickets de quienes trabajan en estos contratos se le asignan automáticamente.'),
            ])
            ->columns(2);
    }
}
