<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;

it('el selector de rol muestra nombres legibles, no los internos', function () {
    $this->seed(RoleSeeder::class);

    $options = User::roleOptions();

    expect($options)->toHaveKeys(['usuario_final', 'agente_soporte', 'tecnico_campo'])
        ->and($options['agente_soporte'])->toBe('Agente de soporte')
        ->and($options['tecnico_campo'])->toBe('Técnico de campo')
        ->and(collect($options)->contains(fn (string $label): bool => str_contains($label, '_')))->toBeFalse();
});

it('la ayuda de departamento menciona a los técnicos de campo, que también lo requieren', function () {
    $form = file_get_contents(app_path('Filament/Resources/Users/Schemas/UserForm.php'));

    expect($form)->toContain("['supervisor_soporte', 'agente_soporte', 'tecnico_campo']")
        ->toContain('agentes, supervisores y técnicos de campo');
});
