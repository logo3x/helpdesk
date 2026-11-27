<?php

use App\Enums\MaintenanceStatus;
use App\Filament\Soporte\Resources\Assets\Pages\ListAssets as SoporteListAssets;
use App\Filament\Soporte\Resources\ScheduledMaintenances\Pages\ListScheduledMaintenances;
use App\Models\Asset;
use App\Models\Department;
use App\Models\ScheduledMaintenance;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ShieldPermissionSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ShieldPermissionSeeder::class]);
    Filament::setCurrentPanel(Filament::getPanel('soporte'));

    $this->department = Department::factory()->create(['can_access_inventory' => true]);
    $this->userWithRole = function (string $role): User {
        $user = User::factory()->create(['department_id' => $this->department->id]);
        $user->assignRole($role);

        return $user;
    };
});

it('el supervisor ve "Programar mantenimiento" tras buscar el activo y el enlace abre el formulario', function () {
    $supervisor = ($this->userWithRole)('supervisor_soporte');
    $asset = Asset::factory()->create(['type' => 'laptop', 'department_id' => $this->department->id, 'asset_tag' => 'TAG-BUSCAR-1']);

    $this->actingAs($supervisor);

    $html = Livewire::test(SoporteListAssets::class)->set('tableSearch', 'TAG-BUSCAR-1')->html();

    expect(preg_match('#href="([^"]*scheduled-maintenances/create[^"]*)"#', $html, $match))->toBe(1);

    $url = html_entity_decode($match[1]);
    $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))
        ->assertOk();

    expect($url)->toContain("asset_id={$asset->id}");
});

it('agentes y técnicos no ven "Programar mantenimiento" porque no pueden crearlos', function (string $role) {
    Asset::factory()->create(['type' => 'laptop', 'department_id' => $this->department->id, 'asset_tag' => 'TAG-BUSCAR-2']);

    $this->actingAs(($this->userWithRole)($role));

    $html = Livewire::test(SoporteListAssets::class)->set('tableSearch', 'TAG-BUSCAR-2')->html();

    expect($html)->not->toContain('scheduled-maintenances/create');
})->with(['agente_soporte', 'tecnico_campo']);

it('la lista de mantenimientos muestra primero lo abierto por fecha cercana y luego lo cerrado más reciente', function () {
    $supervisor = ($this->userWithRole)('supervisor_soporte');
    $make = fn (string $tag, MaintenanceStatus $status, string $date) => ScheduledMaintenance::factory()->create([
        'asset_id' => Asset::factory()->create(['asset_tag' => $tag, 'department_id' => $this->department->id])->id,
        'agent_id' => $supervisor->id,
        'status' => $status,
        'scheduled_at' => $date,
    ]);

    $closedOld = $make('CERRADO-VIEJO', MaintenanceStatus::Cumplido, now()->subMonths(6)->toDateString());
    $openLater = $make('ABIERTO-LUEGO', MaintenanceStatus::Pendiente, now()->addDays(20)->toDateString());
    $closedNew = $make('CERRADO-NUEVO', MaintenanceStatus::Cumplido, now()->subDays(2)->toDateString());
    $openOverdue = $make('ABIERTO-VENCIDO', MaintenanceStatus::Pendiente, now()->subDays(5)->toDateString());
    $awaiting = $make('POR-APROBAR', MaintenanceStatus::PorAprobar, now()->addDays(3)->toDateString());

    $this->actingAs($supervisor);

    Livewire::test(ListScheduledMaintenances::class)
        ->assertCanSeeTableRecords([$openOverdue, $awaiting, $openLater, $closedNew, $closedOld], inOrder: true);
});

it('filtra mantenimientos por un día o un rango de fechas programadas', function () {
    $supervisor = ($this->userWithRole)('supervisor_soporte');
    $make = fn (string $date) => ScheduledMaintenance::factory()->create([
        'asset_id' => Asset::factory()->create(['department_id' => $this->department->id])->id,
        'agent_id' => $supervisor->id,
        'status' => MaintenanceStatus::Pendiente,
        'scheduled_at' => $date,
    ]);

    $march10 = $make('2027-03-10');
    $march15 = $make('2027-03-15');
    $april1 = $make('2027-04-01');

    $this->actingAs($supervisor);

    Livewire::test(ListScheduledMaintenances::class)
        ->filterTable('scheduled_between', ['from' => '2027-03-10', 'until' => '2027-03-10'])
        ->assertCanSeeTableRecords([$march10])
        ->assertCanNotSeeTableRecords([$march15, $april1])
        ->filterTable('scheduled_between', ['from' => '2027-03-01', 'until' => '2027-03-31'])
        ->assertCanSeeTableRecords([$march10, $march15])
        ->assertCanNotSeeTableRecords([$april1]);
});
