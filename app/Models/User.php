<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\KbSuggestionService;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'azure_id', 'avatar_url', 'department_id', 'project_id', 'last_login_at', 'last_login_ip', 'identification', 'position', 'phone', 'asl_accepted_at', 'management_area', 'field', 'location_zone', 'is_azure_pending', 'azure_first_login_at', 'password_must_change', 'email_verified_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use AuditsActivity, HasApiTokens, HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /** Módulo con el que aparece en la bitácora. */
    protected string $auditLogName = 'usuarios';

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->hasAnyRole(['super_admin', 'admin']),
            'soporte' => $this->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte', 'agente_soporte', 'tecnico_campo', 'editor_kb']),
            default => false,
        };
    }

    /**
     * El usuario de sistema (autor de las sugerencias KB) no tiene buzón:
     * sin dirección, el canal de correo lo omite.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->email === KbSuggestionService::SYSTEM_USER_EMAIL ? null : $this->email;
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function requestedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_id');
    }

    /**
     * Contrato en el que trabaja la persona (solicitante de tickets).
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Contratos que atiende el agente: los tickets de quienes trabajan en
     * ellos se le asignan automáticamente.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function attendedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withTimestamps();
    }

    /** @return HasMany<Ticket, $this> */
    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'asl_accepted_at' => 'datetime',
            'kactus_synced_at' => 'datetime',
            'kactus_payload' => 'array',
            'hired_at' => 'date',
            'terminated_at' => 'date',
            'is_azure_pending' => 'boolean',
            'azure_first_login_at' => 'datetime',
            'password_must_change' => 'boolean',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    /**
     * Nombre mostrado en el menú de usuario de Filament.
     * Debe retornar SOLO el nombre porque ui-avatars usa este string
     * para generar las iniciales del círculo. Si aquí metiéramos
     * "(rol)" las iniciales salen feas ("S(" en lugar de "SS").
     *
     * El rol se muestra separado vía Panel::userMenuItems().
     */
    public function getFilamentName(): string
    {
        return $this->name;
    }

    /**
     * Define quién puede ACTIVAR la impersonación (gate global).
     * Los checks por-target se hacen en el visible() del botón.
     */
    public function canImpersonate(): bool
    {
        return $this->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte']);
    }

    /**
     * Define si ESTE usuario puede ser impersonado.
     * Nadie puede impersonar a un super_admin/admin (principio de
     * menor privilegio).
     */
    public function canBeImpersonated(): bool
    {
        return ! $this->hasAnyRole(['super_admin', 'admin']);
    }

    /**
     * Reglas por-target para el botón Impersonate en el panel Soporte:
     * un supervisor_soporte solo puede impersonar a agentes de su
     * propio departamento (no a otros supervisores, ni a agentes de
     * otros deptos, ni a usuarios finales sin relación).
     */
    public function canImpersonateTarget(User $target): bool
    {
        if (! $this->canImpersonate()) {
            return false;
        }

        if (! $target->canBeImpersonated()) {
            return false;
        }

        // Admin y super_admin pueden impersonar a cualquiera (que pase
        // el gate del target).
        if ($this->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        // Supervisor: solo agentes de su mismo depto.
        if ($this->hasRole('supervisor_soporte')) {
            return $target->hasRole('agente_soporte')
                && $target->department_id !== null
                && $target->department_id === $this->department_id;
        }

        return false;
    }

    /**
     * Etiqueta del usuario para Selects de custodio en inventario.
     * Incluye la cédula cuando está cargada para distinguir homónimos
     * (varios "Juan Pérez" en la misma BD).
     */
    public function custodianLabel(): string
    {
        return filled($this->identification)
            ? "{$this->name} · CC {$this->identification} · {$this->email}"
            : "{$this->name} · {$this->email}";
    }

    /**
     * Nombres descriptivos de los roles para selectores y tablas de
     * administración (los nombres de Spatie son internos, en snake_case).
     *
     * @var array<string, string>
     */
    public const ROLE_DESCRIPTIVE_LABELS = [
        'super_admin' => 'Superadministrador',
        'admin' => 'Administrador',
        'supervisor_soporte' => 'Supervisor de soporte',
        'agente_soporte' => 'Agente de soporte',
        'tecnico_campo' => 'Técnico de campo',
        'editor_kb' => 'Editor de la base de conocimiento',
        'usuario_final' => 'Usuario final (empleado)',
    ];

    /**
     * Opciones [nombre interno => nombre descriptivo] de los roles existentes.
     *
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        return Role::query()->orderBy('id')->pluck('name')
            ->mapWithKeys(fn (string $name): array => [$name => self::ROLE_DESCRIPTIVE_LABELS[$name] ?? Str::of($name)->replace('_', ' ')->ucfirst()->toString()])
            ->all();
    }

    /**
     * Etiqueta legible del rol actual del usuario para mostrar en la UI.
     * Los nombres Spatie están en snake_case; aquí se normalizan.
     */
    public function roleLabel(): ?string
    {
        $role = $this->roles->first()?->name;

        if (! $role) {
            return null;
        }

        return match ($role) {
            'super_admin' => 'Super Admin',
            'admin' => 'Administrador',
            'supervisor_soporte' => 'Supervisor',
            'agente_soporte' => 'Agente',
            'tecnico_campo' => 'Técnico',
            'editor_kb' => 'Editor KB',
            'usuario_final' => 'Usuario',
            default => Str::of($role)->replace('_', ' ')->title()->toString(),
        };
    }

    /**
     * Roles operativos cuyo trabajo (mantenimientos, tareas) pasa por
     * aprobación antes de darse por cerrado.
     *
     * @var array<int, string>
     */
    public const APPROVAL_REQUIRED_ROLES = ['agente_soporte', 'tecnico_campo'];

    /**
     * Roles que aprueban trabajo de otros (el supervisor solo dentro de
     * su departamento; admin/super_admin en cualquiera).
     *
     * @var array<int, string>
     */
    public const APPROVER_ROLES = ['supervisor_soporte', 'admin', 'super_admin'];

    /**
     * Regla común de aprobación: el trabajo que entrega este usuario
     * queda "por aprobar" si es agente o técnico y NO tiene además un
     * rol aprobador (supervisor, admin o super_admin).
     */
    public function requiresCompletionApproval(): bool
    {
        return $this->hasAnyRole(self::APPROVAL_REQUIRED_ROLES)
            && ! $this->hasAnyRole(self::APPROVER_ROLES);
    }

    /**
     * ¿Puede este usuario aprobar o devolver el trabajo de $agent?
     *
     * - Nadie aprueba su propio trabajo.
     * - admin/super_admin: siempre.
     * - supervisor_soporte: solo si el trabajo pertenece a su departamento
     *   ($departmentId; si es null se usa el departamento del agente).
     */
    public function canApproveWorkOf(User $agent, ?int $departmentId): bool
    {
        if ($this->is($agent)) {
            return false;
        }

        if ($this->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        if (! $this->hasRole('supervisor_soporte') || $this->department_id === null) {
            return false;
        }

        return (int) $this->department_id === (int) ($departmentId ?? $agent->department_id);
    }

    /**
     * Usuarios a notificar cuando hay trabajo por aprobar: supervisores
     * activos del departamento; si el departamento no tiene supervisor
     * (o no hay departamento), los administradores.
     *
     * @return Collection<int, User>
     */
    public static function approversForDepartment(?int $departmentId, ?User $except = null): Collection
    {
        $active = fn (Builder $query) => $query->where(fn (Builder $q) => $q
            ->whereNull('employment_status')
            ->orWhere('employment_status', '!=', 'terminated'));

        $supervisors = new Collection;

        if ($departmentId !== null) {
            $supervisors = static::query()
                ->whereHas('roles', fn (Builder $r) => $r->where('name', 'supervisor_soporte'))
                ->where('department_id', $departmentId)
                ->tap($active)
                ->when($except, fn (Builder $q) => $q->whereKeyNot($except->getKey()))
                ->get();
        }

        if ($supervisors->isNotEmpty()) {
            return $supervisors;
        }

        return static::query()
            ->whereHas('roles', fn (Builder $r) => $r->whereIn('name', ['admin', 'super_admin']))
            ->tap($active)
            ->when($except, fn (Builder $q) => $q->whereKeyNot($except->getKey()))
            ->get();
    }
}
