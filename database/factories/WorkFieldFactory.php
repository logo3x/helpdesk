<?php

namespace Database\Factories;

use App\Enums\ManagementArea;
use App\Models\WorkField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkField>
 */
class WorkFieldFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_strtoupper(fake()->unique()->city()),
            'management_area' => fake()->randomElement(ManagementArea::cases()),
            'project_id' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
