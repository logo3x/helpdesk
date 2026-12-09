<?php

it('los textos de Filament en español usan «tú» y conservan el resto del paquete', function () {
    app()->setLocale('es');

    expect(__('filament-forms::components.select.placeholder'))->toBe('Selecciona una opción')
        ->and(__('filament-forms::components.select.search_prompt'))->toBe('Escribe para buscar...')
        ->and(__('filament-tables::table.columns.select.placeholder'))->toBe('Selecciona una opción')
        // Claves no sobrescritas siguen saliendo del paquete.
        ->and(__('filament-forms::components.select.loading_message'))->toBe('Cargando...');
});
