<?php

namespace App\Providers\Filament;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Soporte\Widgets\AgentRankingWidget;
use App\Filament\Soporte\Widgets\AgentTrendChart;
use App\Filament\Soporte\Widgets\TicketResolutionMetricsWidget;
use App\Filament\Soporte\Widgets\TicketStatsWidget;
use App\Filament\Soporte\Widgets\WelcomeWidget;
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
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class SoportePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('soporte')
            ->path('soporte')
            // Login unificado: usamos /login (Fortify) como único punto
            // de entrada. Filament redirige a la ruta nombrada `login`
            // automáticamente cuando el guard rechaza el request.
            ->profile()
            // Campana de notificaciones persistente en la topbar.
            // Lee de la tabla `notifications` (canal 'database' de las
             // clases en app/Notifications). Polling cada 30s.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->brandName('Confipetrol Soporte')
            ->brandLogo(asset('images/logo-confipetrol-dark.png'))
            ->brandLogoHeight('2.5rem')
            ->darkModeBrandLogo(asset('images/logo-confipetrol.png'))
            // Tema propio: compila las clases Tailwind de las vistas a medida.
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.hooks.expand-active-group'))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('filament.hooks.refresh-notifications'))
            ->colors([
                'primary' => Color::Sky,
            ])
            ->discoverResources(in: app_path('Filament/Soporte/Resources'), for: 'App\Filament\Soporte\Resources')
            // Bitácora compartida con el panel admin (la ve el coordinador).
            ->resources([
                ActivityLogResource::class,
            ])
            ->discoverPages(in: app_path('Filament/Soporte/Pages'), for: 'App\Filament\Soporte\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Soporte/Widgets'), for: 'App\Filament\Soporte\Widgets')
            ->widgets([
                WelcomeWidget::class,
                TicketStatsWidget::class,
                TicketResolutionMetricsWidget::class,
                AgentRankingWidget::class,
                AgentTrendChart::class,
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
            ])
            ->userMenuItems([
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
