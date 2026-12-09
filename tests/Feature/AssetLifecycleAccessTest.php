<?php

use App\Models\Asset;
use App\Models\User;
use Spatie\Permission\Models\Role;

it('expone la ruta de hoja de vida en el panel admin', function () {
    $asset = Asset::create([
        'asset_tag' => 'LIFE-001',
        'status' => 'active',
    ]);

    $url = route('filament.admin.resources.assets.lifecycle', ['record' => $asset]);

    expect($url)->toContain("/admin/assets/{$asset->id}/historial");
});

it('expone la ruta de hoja de vida en el panel soporte', function () {
    $asset = Asset::create([
        'asset_tag' => 'LIFE-002',
        'status' => 'active',
    ]);

    $url = route('filament.soporte.resources.assets.lifecycle', ['record' => $asset]);

    expect($url)->toContain("/soporte/assets/{$asset->id}/edit/historial");
});

it('no muestra «( núcleos)» en la hoja de vida cuando falta el número de núcleos y se adapta al celular', function () {
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $sinNucleos = Asset::create(['asset_tag' => 'LIFE-003', 'status' => 'active', 'cpu_model' => 'Intel Core i5-1235U']);
    $conNucleos = Asset::create(['asset_tag' => 'LIFE-004', 'status' => 'active', 'cpu_model' => 'Intel Core i7', 'cpu_cores' => 8]);

    $this->actingAs($admin)->get(route('assets.lifecycle.pdf', $sinNucleos))
        ->assertOk()
        ->assertSee('Intel Core i5-1235U')
        ->assertDontSee('núcleos')
        ->assertSee('@media (max-width: 640px)', false);

    $this->actingAs($admin)->get(route('assets.lifecycle.pdf', $conNucleos))
        ->assertSee('Intel Core i7 (8 núcleos)');
});
