<?php

use App\Filament\Soporte\Widgets\SlaComplianceWidget;
use App\Filament\Soporte\Widgets\TicketResolutionMetricsWidget;
use App\Models\SlaConfig;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('«% en SLA» y «Cumplimiento SLA» dan el mismo porcentaje para los mismos tickets', function () {
    $this->seed(RoleSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('soporte'));
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $this->actingAs($admin);

    $sla = SlaConfig::factory()->create();
    $resolved = fn (bool $breached, array $extra = []) => Ticket::factory()->create(array_merge([
        'sla_config_id' => $sla->id,
        'created_at' => now()->subDays(3),
        'resolved_at' => now()->subDay(),
        'resolution_due_at' => now()->subDays(2),
        'resolution_breached' => $breached,
    ], $extra));

    // Vencidos según la fecha, pero dentro del plazo según la marca (pausas):
    // antes «% en SLA» los contaba distinto que la tarjeta de cumplimiento.
    $resolved(false);
    $resolved(false);
    $resolved(true);

    Livewire::test(TicketResolutionMetricsWidget::class)->assertSee('67%');
    Livewire::test(SlaComplianceWidget::class)->assertSee('67%')->assertSee('1 de 3 fuera de plazo');
});
