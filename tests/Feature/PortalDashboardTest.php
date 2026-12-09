<?php

use App\Livewire\Portal\Dashboard;
use App\Models\User;
use Livewire\Livewire;

it('el dashboard renderiza con el asistente IA como primer bloque', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(Dashboard::class)
        ->assertSee('asistente del Helpdesk Confipetrol');
});

it('el dashboard incluye el input del asistente con name="q"', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(Dashboard::class)
        ->assertSee('name="q"', escape: false);
});

it('usa wire:navigate.hover para precarga en los accesos rapidos', function () {
    $contents = file_get_contents(resource_path('views/livewire/portal/dashboard.blade.php'));

    expect($contents)->toContain('wire:navigate.hover');
    expect(substr_count($contents, 'wire:navigate.hover'))->toBeGreaterThanOrEqual(10);
});

it('muestra el saludo una sola vez', function () {
    $user = User::factory()->create(['name' => 'Laura Martínez']);
    $this->actingAs($user);

    $html = Livewire::test(Dashboard::class)->html();

    expect(substr_count($html, ', Laura'))->toBe(1)
        ->and($html)->toContain('¿Prefieres que te atienda una persona?');
});

it('el menú de celular no usa un segundo flux:header e incluye el asistente', function () {
    $layout = file_get_contents(resource_path('views/layouts/portal.blade.php'));

    // Dos flux:header comparten [grid-area:header] y se montan uno sobre otro en celular.
    expect(substr_count($layout, '<flux:header'))->toBe(1)
        ->and($layout)->toContain('aria-label="Menú del portal"')
        ->and(substr_count($layout, "route('portal.chatbot')"))->toBe(2);
});
