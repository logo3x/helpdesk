<?php

use App\Enums\MaintenanceStatus;
use App\Filament\Soporte\Widgets\WelcomeWidget;
use App\Models\Asset;
use App\Models\Department;
use App\Models\ScheduledMaintenance;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ShieldPermissionSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ShieldPermissionSeeder::class]);
    Filament::setCurrentPanel(Filament::getPanel('soporte'));
    $this->department = Department::factory()->create();
});

it('muestra tarjetas uniformes con mis pendientes, tickets, mantenimientos y tareas para un agente', function () {
    $agent = User::factory()->create(['department_id' => $this->department->id]);
    $agent->assignRole('agente_soporte');

    ScheduledMaintenance::factory()->create([
        'agent_id' => $agent->id,
        'asset_id' => Asset::factory()->create()->id,
        'status' => MaintenanceStatus::Pendiente,
        'scheduled_at' => now()->subDays(3),
    ]);
    Task::factory()->create(['assigned_to_id' => $agent->id, 'department_id' => $this->department->id, 'due_at' => now()->addDays(5)]);

    $this->actingAs($agent);

    Livewire::test(WelcomeWidget::class)
        ->assertOk()
        ->assertSee('mis pendientes')
        ->assertSee('tickets a tu cargo')
        ->assertSee('mantenimientos')
        ->assertSee('tareas')
        ->assertSee('1 vencido')
        ->assertDontSee('por aprobar');
});

it('agrega la tarjeta por aprobar para un supervisor', function () {
    $supervisor = User::factory()->create(['department_id' => $this->department->id]);
    $supervisor->assignRole('supervisor_soporte');

    $this->actingAs($supervisor);

    Livewire::test(WelcomeWidget::class)
        ->assertOk()
        ->assertSee('por aprobar')
        ->assertSee('Nada pendiente');
});
