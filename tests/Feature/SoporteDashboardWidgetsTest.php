<?php

use App\Filament\Soporte\Widgets\AgentRankingWidget;
use App\Filament\Soporte\Widgets\AgentTrendChart;
use App\Filament\Soporte\Widgets\MaintenancesKpiWidget;
use App\Filament\Soporte\Widgets\SlaComplianceWidget;
use App\Filament\Soporte\Widgets\TicketResolutionMetricsWidget;
use App\Filament\Soporte\Widgets\TicketStatsWidget;
use App\Filament\Soporte\Widgets\WelcomeWidget;

it('pinta los widgets del Escritorio con la página, sin tarjetas en blanco de carga diferida', function (string $widget) {
    expect($widget::isLazy())->toBeFalse();
})->with([
    WelcomeWidget::class,
    TicketStatsWidget::class,
    SlaComplianceWidget::class,
    TicketResolutionMetricsWidget::class,
    MaintenancesKpiWidget::class,
    AgentRankingWidget::class,
    AgentTrendChart::class,
]);
