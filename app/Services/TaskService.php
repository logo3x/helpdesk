<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Notifications\TaskReviewedNotification;
use App\Notifications\TaskSubmittedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida de las tareas libres (App\Models\Task).
 *
 * Usa la regla común de aprobación de User:
 *   - requiresCompletionApproval(): la entrega de agentes/técnicos queda
 *     "por aprobar".
 *   - canApproveWorkOf(): supervisor del mismo departamento o admin.
 */
class TaskService
{
    /** Longitud mínima del motivo al devolver. */
    public const MIN_REASON_LENGTH = 5;

    /**
     * Roles a los que se les pueden asignar tareas.
     *
     * @var array<int, string>
     */
    public const ASSIGNABLE_ROLES = ['agente_soporte', 'tecnico_campo'];

    /**
     * ¿Puede $creator asignar tareas a $assignee? El asignado debe ser un
     * agente o técnico activo. Admin asigna a cualquiera; supervisor solo
     * a gente de su departamento.
     */
    public function canAssign(User $creator, User $assignee): bool
    {
        if (! $assignee->hasAnyRole(self::ASSIGNABLE_ROLES) || $assignee->employment_status === 'terminated') {
            return false;
        }

        if ($creator->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        return $creator->hasRole('supervisor_soporte')
            && $creator->department_id !== null
            && (int) $creator->department_id === (int) $assignee->department_id;
    }

    /**
     * Crea la tarea y notifica al asignado.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function create(array $attributes, User $creator): Task
    {
        $assignee = User::findOrFail($attributes['assigned_to_id']);

        if (! $this->canAssign($creator, $assignee)) {
            throw new AuthorizationException('No puedes asignar tareas a esta persona.');
        }

        $task = Task::create([
            'status' => TaskStatus::Pendiente,
            'progress_percent' => 0,
            ...$attributes,
            'department_id' => $attributes['department_id'] ?? $assignee->department_id,
            'created_by_id' => $creator->id,
        ]);

        $this->notifyAssignee($task);

        return $task;
    }

    /**
     * Reasigna la tarea a otra persona y la notifica.
     *
     * @throws AuthorizationException
     */
    public function reassign(Task $task, User $assignee, User $actor): void
    {
        if (! $this->canAssign($actor, $assignee)) {
            throw new AuthorizationException('No puedes asignar tareas a esta persona.');
        }

        $task->forceFill(['assigned_to_id' => $assignee->id])->save();

        $this->notifyAssignee($task->refresh());
    }

    public function notifyAssignee(Task $task): void
    {
        $task->assignedTo?->notify(new TaskAssignedNotification($task));
    }

    /** Marca la tarea en progreso (solo si estaba pendiente). */
    public function start(Task $task, User $user): void
    {
        $this->ensureAssigneeOrManager($task, $user);

        if ($task->status !== TaskStatus::Pendiente) {
            return;
        }

        $task->forceFill([
            'status' => TaskStatus::EnProgreso,
            'progress_percent' => max(10, (int) $task->progress_percent),
        ])->save();
    }

    /**
     * Entrega la tarea. Si exige evidencia debe tener al menos un archivo
     * en la colección `evidence`. Quien requiere aprobación la deja "por
     * aprobar" (y se notifica a los aprobadores); el resto la completa.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function submit(Task $task, User $user, ?string $notes = null): void
    {
        $this->ensureAssigneeOrManager($task, $user);

        if (! $task->status->isOpen()) {
            throw ValidationException::withMessages([
                'status' => 'Solo puedes entregar tareas pendientes o en progreso.',
            ]);
        }

        if ($task->requires_evidence && $task->getMedia('evidence')->isEmpty()) {
            throw ValidationException::withMessages([
                'evidence' => 'Esta tarea exige evidencia: adjunta al menos un archivo antes de entregarla.',
            ]);
        }

        $attributes = [
            'progress_percent' => 100,
            'submitted_at' => now(),
        ];

        if (filled($notes)) {
            $attributes['completion_notes'] = trim((string) $notes);
        }

        if ($user->requiresCompletionApproval()) {
            $task->forceFill([...$attributes, 'status' => TaskStatus::PorAprobar])->save();

            User::approversForDepartment($task->approvalDepartmentId(), $user)
                ->each(fn (User $approver) => $approver->notify(new TaskSubmittedNotification($task, $user)));

            return;
        }

        $task->forceFill([
            ...$attributes,
            'status' => TaskStatus::Completada,
            'completed_at' => now(),
        ])->save();
    }

    /** ¿Puede $user aprobar/devolver esta tarea ahora? */
    public function canApprove(User $user, Task $task): bool
    {
        return $task->status === TaskStatus::PorAprobar
            && $task->assignedTo !== null
            && $user->canApproveWorkOf($task->assignedTo, $task->approvalDepartmentId());
    }

    /**
     * Aprueba la entrega: queda completada y se avisa al asignado.
     *
     * @throws AuthorizationException
     */
    public function approve(Task $task, User $approver): void
    {
        if (! $this->canApprove($approver, $task)) {
            throw new AuthorizationException('No puedes aprobar esta tarea.');
        }

        $task->forceFill([
            'status' => TaskStatus::Completada,
            'completed_at' => $task->submitted_at ?? now(),
            'approved_at' => now(),
            'approved_by_id' => $approver->id,
        ])->save();

        $task->assignedTo?->notify(new TaskReviewedNotification($task, $approver, approved: true));
    }

    /**
     * Devuelve la tarea al asignado (vuelve a "en progreso") con el motivo.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function reject(Task $task, User $approver, string $reason): void
    {
        if (! $this->canApprove($approver, $task)) {
            throw new AuthorizationException('No puedes devolver esta tarea.');
        }

        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages([
                'reason' => 'Escribe el motivo de la devolución (mínimo '.self::MIN_REASON_LENGTH.' caracteres).',
            ]);
        }

        $task->forceFill([
            'status' => TaskStatus::EnProgreso,
            'progress_percent' => min(90, (int) $task->progress_percent),
            'rejection_reason' => $reason,
            'rejected_at' => now(),
            'rejection_count' => (int) $task->rejection_count + 1,
        ])->save();

        $task->assignedTo?->notify(new TaskReviewedNotification($task, $approver, approved: false, reason: $reason));
    }

    /** ¿Puede $user cancelar la tarea? Solo su creador o un aprobador. */
    public function canCancel(User $user, Task $task): bool
    {
        if ($task->status->isFinal()) {
            return false;
        }

        if ($task->created_by_id === $user->id) {
            return true;
        }

        return $task->assignedTo !== null
            && $user->canApproveWorkOf($task->assignedTo, $task->approvalDepartmentId());
    }

    /**
     * Cancela la tarea (creador o aprobador).
     *
     * @throws AuthorizationException
     */
    public function cancel(Task $task, User $user): void
    {
        if (! $this->canCancel($user, $task)) {
            throw new AuthorizationException('No puedes cancelar esta tarea.');
        }

        $task->forceFill([
            'status' => TaskStatus::Cancelada,
            'cancelled_at' => now(),
        ])->save();
    }

    /**
     * Solo el asignado (o quien puede gestionarla: creador/aprobador)
     * trabaja la tarea.
     *
     * @throws AuthorizationException
     */
    protected function ensureAssigneeOrManager(Task $task, User $user): void
    {
        if ($task->assigned_to_id === $user->id) {
            return;
        }

        if ($task->created_by_id === $user->id
            || ($task->assignedTo && $user->canApproveWorkOf($task->assignedTo, $task->approvalDepartmentId()))) {
            return;
        }

        throw new AuthorizationException('Esta tarea no está asignada a ti.');
    }
}
