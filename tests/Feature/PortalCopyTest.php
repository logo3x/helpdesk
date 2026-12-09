<?php

/**
 * Textos del portal y del login revisados al grabar los mini manuales.
 */
it('el voto del Centro de ayuda agradece en español', function () {
    $view = file_get_contents(resource_path('views/livewire/portal/kb-show.blade.php'));

    expect($view)->toContain('Gracias por tu opinión')
        ->not->toContain('feedback.');
});

it('el comentario de la encuesta usa flux:field para no montar la etiqueta sobre el cuadro', function () {
    $view = file_get_contents(resource_path('views/livewire/portal/survey-response.blade.php'));

    expect($view)->toMatch('/<flux:field>\s*<flux:label>\s*¿Quieres compartir algo/u');
});

it('el botón de Microsoft del login usa un texto claro para empleados', function () {
    config(['services.azure.client_id' => 'id-de-prueba']);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Entrar con tu cuenta Microsoft de Confipetrol')
        ->assertDontSee('Cuenta corporativa Azure AD');
});
