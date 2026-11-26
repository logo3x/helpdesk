<?php

namespace App\Services;

use App\Enums\MaintenanceStatus;
use App\Models\ScheduledMaintenance;
use App\Models\User;
use App\Notifications\MaintenanceCompletionReviewedNotification;
use App\Notifications\MaintenanceCompletionSubmittedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aprobación de mantenimientos programados marcados como cumplidos por
 * agentes o técnicos (ver User::requiresCompletionApproval()).
 *
 *   submit()  pendiente → por_aprobar (no genera aún el siguiente ciclo)
 *   approve() por_aprobar → cumplido (el observer genera el siguiente ciclo)
 *   reject()  por_aprobar → pendiente con motivo
 */
class MaintenanceApprovalService
{
    /** Longitud mínima del motivo al devolver. */
    public const MIN_REASON_LENGTH = 5;

    /** ¿Marcar "cumplido" por parte de $user debe pasar por aprobación? */
    public function requiresApproval(User $user): bool
    {
        return $user->requiresCompletionApproval();
    }

    /** ¿Puede $user aprobar/devolver este mantenimiento ahora? */
    public function canApprove(User $user, ScheduledMaintenance $maintenance): bool
    {
        if ($maintenance->status !== MaintenanceStatus::PorAprobar) {
            return false;
        }

        $agent = $maintenance->submittedBy ?? $maintenance->agent;

        return $agent !== null
            && $user->canApproveWorkOf($agent, $maintenance->approvalDepartmentId());
    }

    /**
     * Deja el mantenimiento "por aprobar" y avisa a los aprobadores.
     * La evidencia ya debe estar adjunta (el formulario la exige).
     */
    public function submit(ScheduledMaintenance $maintenance, User $submitter): void
    {
        $maintenance->forceFill([
            'status' => MaintenanceStatus::PorAprobar,
            'progress_percent' => 100,
            'submitted_at' => now(),
            'submitted_by_id' => $submitter->id,
        ])->save();

        User::approversForDepartment($maintenance->approvalDepartmentId(), $submitter)
            ->each(fn (User $approver) => $approver->notify(
                new MaintenanceCompletionSubmittedNotification($maintenance, $submitter),
            ));
    }

    /**
     * Aprueba: pasa a cumplido con la fecha de la entrega. El observer
     * registra el historial, actualiza el activo, dispara la encuesta y
     * crea el siguiente mantenimiento según la frecuencia.
     *
     * @throws AuthorizationException
     */
    public function approve(ScheduledMaintenance $maintenance, User $approver): void
    {
        if (! $this->canApprove($approver, $maintenance)) {
            throw new AuthorizationException('No puedes aprobar este mantenimiento.');
        }

        DB::transaction(function () use ($maintenance, $approver): void {
            $maintenance->forceFill([
                'status' => MaintenanceStatus::Cumplido,
                'progress_percent' => 100,
                'completed_at' => $maintenance->submitted_at ?? now(),
                'approved_at' => now(),
                'approved_by_id' => $approver->id,
            ])->save();
        });

        $this->notifyAgent($maintenance, new MaintenanceCompletionReviewedNotification($maintenance, $approver, approved: true));
    }

    /**
     * Devuelve al agente: vuelve a pendiente, guarda el motivo y lo notifica.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function reject(ScheduledMaintenance $maintenance, User $approver, string $reason): void
    {
        if (! $this->canApprove($approver, $maintenance)) {
            throw new AuthorizationException('No puedes devolver este mantenimiento.');
        }

        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages([
                'reason' => 'Escribe el motivo de la devolución (mínimo '.self::MIN_REASON_LENGTH.' caracteres).',
            ]);
        }

        $maintenance->forceFill([
            'status' => MaintenanceStatus::Pendiente,
            'rejection_reason' => $reason,
            'rejected_at' => now(),
            'rejection_count' => (int) $maintenance->rejection_count + 1,
        ])->save();

        $this->notifyAgent($maintenance, new MaintenanceCompletionReviewedNotification($maintenance, $approver, approved: false, reason: $reason));
    }

    protected function notifyAgent(ScheduledMaintenance $maintenance, MaintenanceCompletionReviewedNotification $notification): void
    {
        $agent = $maintenance->submittedBy ?? $maintenance->agent;

        $agent?->notify($notification);
    }
}
