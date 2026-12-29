<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Backups;
use App\Filament\Soporte\Pages\UnifiedSurveysReport;
use App\Filament\Soporte\Resources\KbArticles\KbArticleResource;
use App\Filament\Widgets\AdminStatsWidget;
use App\Filament\Widgets\SlaComplianceByCategoryWidget;
use App\Filament\Widgets\StaleAssetsWidget;
use App\Filament\Widgets\TicketsByStatusChart;
use App\Filament\Widgets\TicketTrendChart;
use App\Http\Middleware\EnsureAslAccepted;
use Awcodes\QuickCreate\QuickCreatePlugin;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use ShuvroRoy\FilamentSpatieLaravelBackup\FilamentSpatieLaravelBackupPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Login unificado: usamos /login (Fortify) como único punto
            // de entrada. Filament redirige a la ruta nombrada `login`
            // automáticamente cuando el guard rechaza el request.
            ->profile()
            // Campana de notificaciones persistente: lee de la tabla
            // `notifications` (las que vienen del canal 'database' en
             // cada Notification::via()). Polling cada 30s para no
             // castigar al servidor pero mantener razonable el refresco.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->brandName('Confipetrol Helpdesk')
            ->brandLogo(asset('images/logo-confipetrol-dark.png'))
            ->brandLogoHeight('2.5rem')
            ->darkModeBrandLogo(asset('images/logo-confipetrol.png'))
            // Tema propio: compila las clases Tailwind de las vistas a medida.
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.hooks.expand-active-group'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.hooks.refresh-notifications'))
            ->colors([
                'primary' => Color::Amber,
            ])
            // Solo un grupo de navegación (Configuración) colapsado por
            // default. El resto de items van al nivel raíz, como Escritorio.
            ->navigationGroups([
                NavigationGroup::make('Configuración')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->resources([
                // Reutilizamos el KbArticleResource del panel Soporte —
                // el admin necesita ver y editar KB también, no solo el
                // equipo operativo. El resource es idéntico, solo cambia
                // el panel donde vive.
                KbArticleResource::class,
            ])
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
                // Informe unificado de encuestas (tickets + mantenimientos),
                // compartido con el panel Soporte.
                UnifiedSurveysReport::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AdminStatsWidget::class,
                TicketsByStatusChart::class,
                TicketTrendChart::class,
                SlaComplianceByCategoryWidget::class,
                StaleAssetsWidget::class,
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make(),
                QuickCreatePlugin::make(),
                GlobalSearchModalPlugin::make(),
                // Página propia de respaldos (estado, tabla por tipo y
                // respaldos en cola). Ver App\Filament\Pages\Backups.
                FilamentSpatieLaravelBackupPlugin::make()
                    ->usingPage(Backups::class)
                    ->authorize(fn (): bool => auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false)
                    ->navigationGroup('Configuración')
                    ->navigationLabel('Respaldos')
                    ->navigationIcon('heroicon-o-circle-stack')
                    ->navigationSort(100),
            ])
            ->userMenuItems([
                // Sustituye el label por defecto "Perfil" por el nombre
                // del usuario. Sigue llevando a la página de edición de perfil.
                'profile' => MenuItem::make()
                    ->label(fn () => auth()->user()?->name ?? 'Perfil')
                    ->icon('heroicon-o-user-circle')
                    ->url(fn () => Filament::getProfileUrl()),
                'role' => MenuItem::make()
                    ->label(fn () => auth()->user()?->roleLabel() ?? 'Sin rol')
                    ->icon('heroicon-o-identification')
                    ->url('#')
                    ->sort(1),
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureAslAccepted::class,
            ]);
    }
}
