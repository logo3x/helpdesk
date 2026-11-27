<?php

namespace App\Models;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Concerns\AuditsActivity;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Tarea libre asignada por un supervisor/admin a un agente o técnico.
 *
 * Ciclo de vida (ver App\Services\TaskService):
 *   pendiente → en_progreso → entrega:
 *     - quien requiere aprobación → por_aprobar → completada | en_progreso (devuelta)
 *     - supervisor/admin          → completada
 *   pendiente | en_progreso | por_aprobar → cancelada
 *
 * La evidencia (fotos, actas, PDF) vive en la colección `evidence` de
 * Spatie MediaLibrary, en disco privado.
 */
class Task extends Model implements HasMedia
{
    /** @use HasFactory<TaskFactory> */
    use AuditsActivity, HasFactory, InteractsWithMedia, SoftDeletes;

    /** Módulo con el que aparece en la bitácora. */
    protected string $auditLogName = 'tareas';

    /** @var array<int, string> */
    protected array $auditExcept = ['notified_due_at', 'notified_overdue_at'];

    protected $fillable = [
        'title',
        'description',
        'department_id',
        'assigned_to_id',
        'created_by_id',
        'priority',
        'due_at',
        'status',
        'progress_percent',
        'requires_evidence',
        'completion_notes',
        'submitted_at',
        'approved_at',
        'approved_by_id',
        'rejected_at',
        'rejection_reason',
        'rejection_count',
        'completed_at',
        'cancelled_at',
        'notified_due_at',
        'notified_overdue_at',
    ];

    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'status' => TaskStatus::class,
            'due_at' => 'datetime',
            'progress_percent' => 'integer',
            'requires_evidence' => 'boolean',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'rejection_count' => 'integer',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'notified_due_at' => 'datetime',
            'notified_overdue_at' => 'datetime',
        ];
    }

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

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    /**
     * Departamento que decide quién aprueba: el de la tarea; si no
     * tiene, el del asignado.
     */
    public function approvalDepartmentId(): ?int
    {
        $departmentId = $this->department_id ?? $this->assignedTo?->department_id;

        return $departmentId !== null ? (int) $departmentId : null;
    }

    /** URL absoluta de la tarea en el panel /soporte (para correos y campanita). */
    public function panelUrl(): string
    {
        return url("/soporte/tasks/{$this->id}/edit");
    }

    /** True si está abierta (pendiente/en progreso) y la fecha límite ya pasó. */
    public function isOverdue(): bool
    {
        return $this->status instanceof TaskStatus
            && $this->status->isOpen()
            && $this->due_at !== null
            && $this->due_at->isPast();
    }

    /** True si está abierta y vence dentro de las próximas $hours horas. */
    public function isDueSoon(int $hours = 48): bool
    {
        return $this->status instanceof TaskStatus
            && $this->status->isOpen()
            && $this->due_at !== null
            && ! $this->due_at->isPast()
            && $this->due_at->lte(now()->addHours($hours));
    }

    /** True si fue devuelta por el aprobador y sigue abierta. */
    public function wasReturned(): bool
    {
        return $this->status instanceof TaskStatus
            && $this->status->isOpen()
            && $this->rejected_at !== null
            && filled($this->rejection_reason);
    }

    /**
     * Tareas abiertas (pendiente o en progreso).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', TaskStatus::openValues());
    }

    /**
     * Tareas abiertas con fecha límite vencida.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->open()
            ->whereNotNull('due_at')
            ->where('due_at', '<', now());
    }

    /**
     * Tareas abiertas que vencen dentro de las próximas $hours horas
     * (no incluye las ya vencidas).
     *
     * @param  Builder<self>  $query
     */
    public function scopeDueSoon(Builder $query, int $hours = 48): void
    {
        $query->open()
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [now(), now()->addHours($hours)]);
    }

    /**
     * Tareas asignadas a $user.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForAssignee(Builder $query, User $user): void
    {
        $query->where('assigned_to_id', $user->id);
    }

    /**
     * Tareas "por aprobar" que $approver puede aprobar: todas para
     * admin/super_admin; para un supervisor, las de su departamento (o,
     * si la tarea no tiene departamento, las de asignados de su
     * departamento). Nunca las propias.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingApprovalFor(Builder $query, User $approver): void
    {
        $query->where('status', TaskStatus::PorAprobar->value)
            ->where('assigned_to_id', '!=', $approver->id);

        if ($approver->hasAnyRole(['super_admin', 'admin'])) {
            return;
        }

        if (! $approver->hasRole('supervisor_soporte') || $approver->department_id === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $departmentId = $approver->department_id;

        $query->where(fn (Builder $q) => $q
            ->where('department_id', $departmentId)
            ->orWhere(fn (Builder $q2) => $q2
                ->whereNull('department_id')
                ->whereHas('assignedTo', fn (Builder $u) => $u->where('department_id', $departmentId))));
    }

    /**
     * Tareas que $user puede ver en el panel: admin todas; supervisor las
     * de su departamento + las que creó o tiene asignadas; agente/técnico
     * solo las suyas.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return;
        }

        if ($user->hasRole('supervisor_soporte')) {
            $query->where(function (Builder $q) use ($user): void {
                $q->where('assigned_to_id', $user->id)
                    ->orWhere('created_by_id', $user->id);

                if ($user->department_id) {
                    $q->orWhere('department_id', $user->department_id)
                        ->orWhereHas('assignedTo', fn (Builder $users) => $users->where('department_id', $user->department_id));
                }
            });

            return;
        }

        $query->where('assigned_to_id', $user->id);
    }
}
