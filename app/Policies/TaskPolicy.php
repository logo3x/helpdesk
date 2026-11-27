<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

/**
 * Autorización del módulo Tareas (panel /soporte).
 *
 * Igual que ScheduledMaintenancePolicy, se basa en roles (no en permisos
 * de Shield):
 *   - super_admin/admin: todo.
 *   - supervisor_soporte: crea y gestiona tareas de su departamento (el
 *     scope de visibilidad vive en Task::scopeVisibleTo()).
 *   - agente_soporte/tecnico_campo: ven y trabajan solo sus tareas; no
 *     crean ni borran.
 */
class TaskPolicy
{
    /** @var array<int, string> */
    protected const MANAGER_ROLES = ['super_admin', 'admin', 'supervisor_soporte'];

    /** @var array<int, string> */
    protected const PANEL_ROLES = ['super_admin', 'admin', 'supervisor_soporte', 'agente_soporte', 'tecnico_campo'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::PANEL_ROLES);
    }

    public function view(User $user, Task $task): bool
    {
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        if ($task->assigned_to_id === $user->id || $task->created_by_id === $user->id) {
            return true;
        }

        return $user->hasRole('supervisor_soporte')
            && $user->department_id !== null
            && (
                (int) $task->department_id === (int) $user->department_id
                || (int) $task->assignedTo?->department_id === (int) $user->department_id
            );
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGER_ROLES);
    }

    /**
     * Editar = el asignado trabaja su tarea (progreso, evidencia, notas)
     * o un gestor la ajusta. En tareas cerradas el formulario queda en
     * solo lectura (TaskForm), pero se pueden abrir para consultarlas.
     */
    public function update(User $user, Task $task): bool
    {
        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }

        return $user->hasRole('supervisor_soporte') && $this->view($user, $task);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasAnyRole(self::MANAGER_ROLES);
    }

    public function restore(User $user, Task $task): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function restoreAny(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function forceDelete(User $user, Task $task): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }
}
