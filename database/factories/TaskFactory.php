<?php

namespace Database\Factories;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => ucfirst($this->faker->words(4, true)),
            'description' => $this->faker->paragraph(),
            'department_id' => null,
            'assigned_to_id' => User::factory(),
            'created_by_id' => User::factory(),
            'priority' => TicketPriority::Media,
            'due_at' => now()->addDays(5),
            'status' => TaskStatus::Pendiente,
            'progress_percent' => 0,
            'requires_evidence' => false,
        ];
    }

    public function inProgress(): self
    {
        return $this->state([
            'status' => TaskStatus::EnProgreso,
            'progress_percent' => 50,
        ]);
    }

    public function awaitingApproval(): self
    {
        return $this->state([
            'status' => TaskStatus::PorAprobar,
            'progress_percent' => 100,
            'submitted_at' => now(),
        ]);
    }

    public function completed(): self
    {
        return $this->state([
            'status' => TaskStatus::Completada,
            'progress_percent' => 100,
            'completed_at' => now(),
        ]);
    }

    public function overdue(): self
    {
        return $this->state([
            'due_at' => now()->subDay(),
            'status' => TaskStatus::EnProgreso,
        ]);
    }

    public function requiringEvidence(): self
    {
        return $this->state(['requires_evidence' => true]);
    }
}
