<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('la migración de campos no se cae con nombres que solo difieren en tildes o mayúsculas y se puede reintentar', function () {
    User::factory()->create(['field' => 'Bogotá']);
    User::factory()->create(['field' => 'bogota']);
    User::factory()->create(['field' => 'PORE']);

    $migration = require database_path('migrations/2026_12_09_154827_create_work_fields_table.php');

    $migration->up();
    $migration->up();

    expect(DB::table('work_fields')->pluck('name')->all())->toEqualCanonicalizing(['Bogotá', 'PORE']);
});
