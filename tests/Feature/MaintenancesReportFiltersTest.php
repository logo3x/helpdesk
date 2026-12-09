<?php

use App\Enums\MaintenanceStatus;
use App\Filament\Soporte\Pages\MaintenancesReport;
use App\Models\Asset;
use App\Models\Department;
use App\Models\ScheduledMaintenance;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'supervisor_soporte', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'agente_soporte', 'guard_name' => 'web']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
    $this->actingAs($this->admin);
});

it('filtra el informe por gerencia (management_area)', function () {
    $assetHSEQ = Asset::factory()->create(['management_area' => 'HSEQ']);
    $assetOps = Asset::factory()->create(['management_area' => 'Operaciones']);

    ScheduledMaintenance::factory()->create([
        'asset_id' => $assetHSEQ->id,
        'status' => MaintenanceStatus::Cumplido,
        'scheduled_at' => now()->subDays(10),
    ]);
    ScheduledMaintenance::factory()->create([
        'asset_id' => $assetOps->id,
        'status' => MaintenanceStatus::Cumplido,
        'scheduled_at' => now()->subDays(10),
    ]);

    $page = new MaintenancesReport;
    $page->managementArea = 'HSEQ';

    $data = $page->getViewData();

    expect($data['kpi']['total'])->toBe(1);
    expect($data['activeFilters'])->toHaveKey('Gerencia');
    expect($data['activeFilters']['Gerencia'])->toBe('HSEQ');
});

it('filtra por agente', function () {
    $agentA = User::factory()->create(['name' => 'Agente A']);
    $agentB = User::factory()->create(['name' => 'Agente B']);
    $agentA->assignRole('agente_soporte');
    $agentB->assignRole('agente_soporte');

    $asset = Asset::factory()->create();

    ScheduledMaintenance::factory()->create([
        'asset_id' => $asset->id,
        'agent_id' => $agentA->id,
        'scheduled_at' => now()->subDays(5),
    ]);
    ScheduledMaintenance::factory()->create([
        'asset_id' => $asset->id,
        'agent_id' => $agentB->id,
        'scheduled_at' => now()->subDays(5),
    ]);

    $page = new MaintenancesReport;
    $page->agentId = $agentA->id;

    expect($page->getViewData()['kpi']['total'])->toBe(1);
});

it('calcula distribución por gerencia con porcentaje de cumplimiento', function () {
    $asset = Asset::factory()->create(['management_area' => 'HSEQ']);

    ScheduledMaintenance::factory()->create([
        'asset_id' => $asset->id,
        'status' => MaintenanceStatus::Cumplido,
        'scheduled_at' => now()->subDays(10),
    ]);
    ScheduledMaintenance::factory()->create([
        'asset_id' => $asset->id,
        'status' => MaintenanceStatus::NoCumplido,
        'scheduled_at' => now()->subDays(10),
    ]);

    $page = new MaintenancesReport;
    $data = $page->getViewData();

    expect($data['byManagementArea'])->toHaveCount(1);
    expect($data['byManagementArea'][0]['label'])->toBe('HSEQ');
    expect($data['byManagementArea'][0]['total'])->toBe(2);
    expect($data['byManagementArea'][0]['cumplidos'])->toBe(1);
    expect($data['byManagementArea'][0]['compliance_pct'])->toBe(50);
});

it('filterOptions incluye catálogos no vacíos de los activos existentes', function () {
    Asset::factory()->create(['management_area' => 'HSEQ', 'field' => 'PORE', 'location_zone' => 'ZONA 1']);
    Asset::factory()->create(['management_area' => 'Operaciones', 'field' => 'CARUPANA', 'location_zone' => 'ZONA 2']);

    $page = new MaintenancesReport;
    $data = $page->getViewData();

    expect(array_keys($data['filterOptions']['managementAreas']))
        ->toContain('HSEQ')
        ->toContain('Operaciones');
    expect(array_keys($data['filterOptions']['zones']))
        ->toContain('ZONA 1')
        ->toContain('ZONA 2');
});

it('el supervisor ve en el informe los mantenimientos de su equipo aunque el activo sea de otro departamento', function () {
    $ti = Department::factory()->create();
    $ops = Department::factory()->create();

    $supervisor = User::factory()->create(['department_id' => $ti->id]);
    $supervisor->assignRole('supervisor_soporte');
    $agente = User::factory()->create(['department_id' => $ti->id]);
    $agente->assignRole('agente_soporte');
    $ajeno = User::factory()->create(['department_id' => $ops->id]);
    $ajeno->assignRole('agente_soporte');

    $activoOps = Asset::factory()->create(['department_id' => $ops->id]);

    ScheduledMaintenance::factory()->create([
        'asset_id' => $activoOps->id, 'agent_id' => $agente->id,
        'status' => MaintenanceStatus::Cumplido, 'scheduled_at' => now()->subDays(3),
    ]);
    ScheduledMaintenance::factory()->create([
        'asset_id' => $activoOps->id, 'agent_id' => $ajeno->id, 'created_by_id' => $ajeno->id,
        'status' => MaintenanceStatus::Cumplido, 'scheduled_at' => now()->subDays(3),
    ]);

    $this->actingAs($supervisor);

    expect((new MaintenancesReport)->getViewData()['kpi']['total'])->toBe(1);
});
