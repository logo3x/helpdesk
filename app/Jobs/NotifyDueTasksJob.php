<?php

namespace App\Jobs;

use App\Models\Task;
use App\Notifications\TaskDueNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Corre diariamente (routes/console.php) y avisa al asignado de cada
 * tarea abierta:
 *   - una vez cuando vence en las próximas 24 horas (notified_due_at);
 *   - una vez cuando ya venció (notified_overdue_at).
 */
class NotifyDueTasksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Ventana (en horas) del aviso "vence pronto". */
    public const DUE_SOON_HOURS = 24;

    public function handle(): void
    {
        Task::query()
            ->dueSoon(self::DUE_SOON_HOURS)
            ->whereNull('notified_due_at')
            ->with('assignedTo')
            ->get()
            ->each(function (Task $task): void {
                $task->assignedTo?->notify(new TaskDueNotification($task));
                $task->forceFill(['notified_due_at' => now()])->saveQuietly();
            });

        Task::query()
            ->overdue()
            ->whereNull('notified_overdue_at')
            ->with('assignedTo')
            ->get()
            ->each(function (Task $task): void {
                $task->assignedTo?->notify(new TaskDueNotification($task, overdue: true));
                $task->forceFill(['notified_overdue_at' => now()])->saveQuietly();
            });
    }
}
