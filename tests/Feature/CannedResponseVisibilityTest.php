<?php

use App\Models\CannedResponse;
use App\Models\Category;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->ti = Department::factory()->create();
    $this->agent = User::factory()->create(['department_id' => $this->ti->id]);
    $this->agent->assignRole('agente_soporte');
    $this->colleague = User::factory()->create(['department_id' => $this->ti->id]);
    $this->colleague->assignRole('agente_soporte');
    $this->category = Category::factory()->create(['department_id' => $this->ti->id]);
});

function cannedResponse(array $attributes): CannedResponse
{
    return CannedResponse::create(array_merge([
        'title' => fake()->sentence(3),
        'body' => 'Texto',
        'is_shared' => true,
        'is_active' => true,
        'sort_order' => 0,
    ], $attributes));
}

it('no ofrece a otros agentes las respuestas no compartidas', function () {
    $shared = cannedResponse(['created_by_id' => $this->colleague->id, 'category_id' => $this->category->id]);
    $private = cannedResponse(['created_by_id' => $this->colleague->id, 'category_id' => $this->category->id, 'is_shared' => false]);

    expect(CannedResponse::optionsFor($this->agent))
        ->toHaveKey($shared->id)
        ->not->toHaveKey($private->id);
});

it('ofrece al creador sus propias respuestas no compartidas', function () {
    $mine = cannedResponse(['created_by_id' => $this->agent->id, 'is_shared' => false]);

    expect(CannedResponse::optionsFor($this->agent))->toHaveKey($mine->id);
});

it('mantiene el filtro por departamento y por activas', function () {
    $otherDepartment = Category::factory()->create(['department_id' => Department::factory()->create()->id]);
    $foreign = cannedResponse(['created_by_id' => $this->colleague->id, 'category_id' => $otherDepartment->id]);
    $inactive = cannedResponse(['created_by_id' => $this->colleague->id, 'is_active' => false]);
    $global = cannedResponse(['created_by_id' => $this->colleague->id]);

    expect(CannedResponse::optionsFor($this->agent))
        ->toHaveKey($global->id)
        ->not->toHaveKey($foreign->id)
        ->not->toHaveKey($inactive->id);
});

it('no permite cargar una respuesta privada ajena por id', function () {
    $private = cannedResponse(['created_by_id' => $this->colleague->id, 'is_shared' => false]);

    expect(CannedResponse::query()->availableFor($this->agent)->find($private->id))->toBeNull();
});
