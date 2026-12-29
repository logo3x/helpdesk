<?php

namespace App\Models;

use App\Enums\TicketImpact;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TicketUrgency;
use App\Observers\TicketObserver;
use App\Services\TicketAttachmentService;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\File;

#[ObservedBy(TicketObserver::class)]
class Ticket extends Model implements HasMedia
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, InteractsWithMedia, LogsActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'priority', 'impact', 'urgency', 'assigned_to_id', 'department_id', 'category_id'])
            ->logOnlyDirty()
            ->useLogName('tickets')
            ->setDescriptionForEvent(fn (string $eventName): string => "Ticket {$this->number} fue {$eventName}");
    }

    /**
     * Adjuntos en disco privado: solo se sirven por la ruta autenticada
     * tickets.attachments.show. Los antiguos pueden seguir en "public"
     * (ver tickets:move-attachments-private).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(TicketAttachmentService::COLLECTION)
            ->useDisk(TicketAttachmentService::DISK)
            ->acceptsFile(fn (File $file): bool => TicketAttachmentService::isAcceptable($file));
    }

    protected $fillable = [
        'number',
        'subject',
        'description',
        'status',
        'priority',
        'impact',
        'urgency',
        'requester_id',
        'requester_zone',
        'requester_field',
        'requester_project_id',
        'assigned_to_id',
        'department_id',
        'category_id',
        'sla_config_id',
        'first_responded_at',
        'resolved_at',
        'resolution_submitted_at',
        'resolution_submitted_by_id',
        'resolution_approved_at',
        'resolution_approved_by_id',
        'resolution_rejected_count',
        'closed_at',
        'reopened_at',
        'first_response_due_at',
        'resolution_due_at',
        'first_response_breached',
        'resolution_breached',
        'paused_minutes',
        'paused_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'impact' => TicketImpact::class,
            'urgency' => TicketUrgency::class,
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'resolution_submitted_at' => 'datetime',
            'resolution_approved_at' => 'datetime',
            'resolution_rejected_count' => 'integer',
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'first_response_breached' => 'boolean',
            'resolution_breached' => 'boolean',
            'paused_minutes' => 'integer',
            'paused_at' => 'datetime',
        ];
    }

    /**
     * "Zona 3 · Campo PORE" del solicitante al crear el ticket, o null.
     */
    public function requesterLocationLabel(): ?string
    {
        $parts = array_filter([
            $this->requester_zone,
            filled($this->requester_field) ? 'Campo '.$this->requester_field : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** @return BelongsTo<Project, $this> */
    public function requesterProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'requester_project_id');
    }

    /**
     * Contrato del solicitante: el guardado en el ticket o, en tickets
     * anteriores, el ligado a su campo en el catálogo. Null si no hay.
     */
    public function requesterContractLabel(): ?string
    {
        if ($this->requester_project_id !== null) {
            return $this->requesterProject?->label;
        }

        if (blank($this->requester_field)) {
            return null;
        }

        return WorkField::query()
            ->with('project:id,code,name')
            ->where('name', $this->requester_field)
            ->first()?->project?->label;
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolutionSubmittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolution_submitted_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolutionApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolution_approved_by_id');
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<SlaConfig, $this> */
    public function slaConfig(): BelongsTo
    {
        return $this->belongsTo(SlaConfig::class);
    }

    /** @return HasMany<EscalationLog, $this> */
    public function escalationLogs(): HasMany
    {
        return $this->hasMany(EscalationLog::class);
    }

    /** @return HasMany<TicketComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    /** @return HasMany<TicketComment, $this> */
    public function publicComments(): HasMany
    {
        return $this->hasMany(TicketComment::class)->where('is_private', false);
    }

    /** @return HasOne<SatisfactionSurvey, $this> */
    public function satisfactionSurvey(): HasOne
    {
        return $this->hasOne(SatisfactionSurvey::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', TicketStatus::openCases());
    }

    /**
     * Tickets con la resolución entregada por el agente y pendiente de
     * aprobación del coordinador.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingApproval(Builder $query): void
    {
        $query->where('status', TicketStatus::PorAprobar);
    }

    /**
     * Tickets "Por aprobar" que $approver puede aprobar o devolver: todos
     * para admin/super_admin y los de su departamento para el supervisor.
     * Mismo criterio que TicketService::canApproveResolution().
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingApprovalFor(Builder $query, User $approver): void
    {
        $query->where('status', TicketStatus::PorAprobar);

        if ($approver->hasAnyRole(['super_admin', 'admin'])) {
            return;
        }

        if ($approver->hasRole('supervisor_soporte') && $approver->department_id !== null) {
            $query->where('department_id', $approver->department_id);

            return;
        }

        $query->whereRaw('1 = 0');
    }
}
