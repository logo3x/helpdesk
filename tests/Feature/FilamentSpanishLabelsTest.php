<?php

use App\Filament\Resources\Users\UserResource;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Symfony\Component\Finder\Finder;

it('los nombres de recursos de Filament van en mayúscula solo al inicio', function (string $panelId) {
    $panel = Filament::getPanel($panelId);

    foreach ($panel->getResources() as $resource) {
        foreach ([$resource::getTitleCaseModelLabel(), $resource::getTitleCasePluralModelLabel()] as $label) {
            // Ninguna palabra después de la primera empieza en mayúscula, salvo siglas (SLA, TI, KB…).
            // Cada parte separada por « / » es su propio inicio (p. ej. «Proyectos / Contratos»).
            $words = collect(explode(' / ', $label))->flatMap(fn (string $part): array => array_slice(preg_split('/\s+/u', $part), 1))->all();
            $titleCased = array_filter($words, fn (string $word): bool => preg_match('/^\p{Lu}\p{Ll}/u', $word) === 1);

            expect($titleCased)->toBeEmpty("«{$label}» ({$resource}) usa mayúsculas de estilo inglés");
        }
    }
})->with(['admin', 'soporte']);

it('los botones de IA no repiten el ícono de destellos con un emoji', function (string $file) {
    // Los botones ya llevan un heroicon; el emoji ✨/🪄 en el texto lo duplicaba.
    expect(file_get_contents(app_path($file)))
        ->toContain("->icon('heroicon-o-sparkles')")
        ->not->toContain("->label('✨")
        ->not->toContain("->label('🪄");
})->with(['Filament/Concerns/HasAiContentActions.php', 'Filament/Concerns/HasKbAiDraftAction.php']);

it('los KPI de mantenimientos y la tabla del equipo caben a 1280 px', function () {
    $kpis = file_get_contents(resource_path('views/filament/soporte/widgets/maintenances-kpi.blade.php'));
    $team = file_get_contents(resource_path('views/filament/soporte/pages/team-pending-work.blade.php'));

    // 7 columnas solo en pantallas anchas; en portátiles (con barra lateral) van 4.
    expect($kpis)->toContain('@media (min-width:1536px) { .mk-grid { grid-template-columns:repeat(7')
        ->not->toContain('min-width:1200px')
        // Los encabezados de la tabla del equipo pueden partirse en dos líneas.
        ->and($team)->not->toContain('<th class="whitespace-nowrap px-3');
});

it('los paneles abren el grupo del menú que contiene la página activa', function (string $panelId) {
    $panel = Filament::getPanel($panelId);
    Filament::setCurrentPanel($panel);
    $panel->boot();

    $html = FilamentView::renderHook(PanelsRenderHook::BODY_END)->toHtml();

    expect($html)->toContain('.fi-sidebar-group.fi-active')
        ->toContain('toggleCollapsedGroup');
})->with(['admin', 'soporte']);

it('respaldos usa un solo formato de hora y la insignia no se encoge', function () {
    $view = file_get_contents(resource_path('views/filament/pages/backups.blade.php'));

    // format('… a') da «am»; translatedFormat da «a. m.» como la tabla de Filament.
    expect($view)->not->toContain("->format('d/m/Y h:i a')")
        ->toContain('<x-filament::badge class="shrink-0"');
});

it('no usa label vacío para ocultar etiquetas: Filament lo ignora y muestra el nombre interno en inglés', function () {
    $offenders = collect(Finder::create()->files()->in(app_path('Filament'))->name('*.php'))
        ->filter(fn ($file): bool => str_contains($file->getContents(), "->label('')"))
        ->map(fn ($file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBeEmpty();
});

it('el nombre singular de cada recurso va en minúscula para que «Crear :label» diga «Crear usuario»', function () {
    $resources = collect(glob(app_path('Filament/**/Resources/*/*Resource.php')) ?: [])
        ->merge(glob(app_path('Filament/Resources/*/*Resource.php')) ?: [])
        ->unique();

    expect($resources)->not->toBeEmpty();

    foreach ($resources as $file) {
        if (preg_match('/\$modelLabel = \'(.)/u', file_get_contents($file), $match)) {
            expect(mb_strtolower($match[1]))->toBe($match[1], basename($file));
        }
    }

    expect(UserResource::getModelLabel())->toBe('usuario');
});
