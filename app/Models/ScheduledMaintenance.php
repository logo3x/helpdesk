<?php

namespace App\Models;

use App\Enums\MaintenanceFrequency;
use App\Enums\MaintenanceStatus;
use App\Models\Concerns\AuditsActivity;
use App\Observers\ScheduledMaintenanceObserver;
use Database\Factories\ScheduledMaintenanceFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Programación individual de un mantenimiento sobre un activo.
 *
 * Ciclo de vida:
 *   pendiente → (edición del agente) → cumplido | no_cumplido
 *   pendiente → por_aprobar (agente/técnico marca cumplido)
 *             → cumplido (aprobado) | pendiente (devuelto con motivo)
 *
 * Al cerrar (cumplido/no_cumplido), el observer auto-genera la siguiente
 * ocurrencia según la frecuencia (cuatrimestral=120d, anual=365d) para
 * mantener el ciclo activo sin intervención manual.
 *
 * Cuando el agente marca el mantenimiento como "cumplido" puede (y debe)
 * adjuntar evidencia: fotos del equipo, acta firmada, PDF de pruebas.
 * Los adjuntos viven en la colección `evidence` de Spatie MediaLibrary.
 */
#[ObservedBy(ScheduledMaintenanceObserver::class)]
class ScheduledMaintenance extends Model implements HasMedia
{
    /** @use HasFactory<ScheduledMaintenanceFactory> */
    use AuditsActivity, HasFactory, InteractsWithMedia, SoftDeletes;

    /** Módulo con el que aparece en la bitácora. */
    protected string $auditLogName = 'mantenimientos';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('evidence')
            ->useDisk('local')
            ->acceptsMimeTypes([
                'application/pdf',
                'image/jpeg',
                'image/png',
                'image/webp',
                'image/heic',
            ]);
    }

    protected $fillable = [
        'asset_id',
        'agent_id',
        'created_by_id',
        'parent_id',
        'scheduled_at',
        'status',
        'progress_percent',
        'frequency',
        'observations',
        'not_completed_reason',
        'completed_at',
        'notified_agent_at',
        'notified_due_at',
        'submitted_at',
        'submitted_by_id',
        'approved_at',
        'approved_by_id',
        'rejected_at',
        'rejection_reason',
        'rejection_count',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'date',
            'completed_at' => 'datetime',
            'status' => MaintenanceStatus::class,
            'frequency' => MaintenanceFrequency::class,
            'progress_percent' => 'integer',
            'notified_agent_at' => 'datetime',
            'notified_due_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'rejection_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** Días equivalentes a la frecuencia. */
    public function frequencyDays(): int
    {
        return $this->frequency?->days() ?? 0;
    }

    /**
     * Departamento al que pertenece el mantenimiento (decide quién lo
     * aprueba): el del activo; si el activo no tiene, el del agente.
     */
    public function approvalDepartmentId(): ?int
    {
        $departmentId = $this->asset?->department_id ?? $this->agent?->department_id;

        return $departmentId !== null ? (int) $departmentId : null;
    }

    /** True si fue devuelto por el aprobador y sigue pendiente de corregir. */
    public function wasReturned(): bool
    {
        return $this->status === MaintenanceStatus::Pendiente
            && $this->rejected_at !== null
            && filled($this->rejection_reason);
    }

    /**
     * Mantenimientos "por aprobar" que $approver puede aprobar: todos para
     * admin/super_admin; para un supervisor, los de activos de su
     * departamento (o, si el activo no tiene departamento, los de agentes
     * de su departamento). Nunca los propios.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingApprovalFor(Builder $query, User $approver): void
    {
        $query->where('status', MaintenanceStatus::PorAprobar->value)
            ->where('agent_id', '!=', $approver->id);

        if ($approver->hasAnyRole(['super_admin', 'admin'])) {
            return;
        }

        if (! $approver->hasRole('supervisor_soporte') || $approver->department_id === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $departmentId = $approver->department_id;

        $query->where(fn (Builder $q) => $q
            ->whereHas('asset', fn (Builder $a) => $a->where('department_id', $departmentId))
            ->orWhere(fn (Builder $q2) => $q2
                ->whereHas('asset', fn (Builder $a) => $a->whereNull('department_id'))
                ->whereHas('agent', fn (Builder $u) => $u->where('department_id', $departmentId))));
    }

    /** True si el mantenimiento ya venció (fecha pasada + status pendiente). */
    public function isOverdue(): bool
    {
        return $this->status === MaintenanceStatus::Pendiente
            && $this->scheduled_at->isPast();
    }
}
