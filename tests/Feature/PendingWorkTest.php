<?php

use App\Enums\MaintenanceStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Filament\Soporte\Pages\MyPendingWork;
use App\Filament\Soporte\Pages\TeamPendingWork;
use App\Models\Asset;
use App\Models\Department;
use App\Models\KbArticle;
use App\Models\ScheduledMaintenance;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\MaintenanceApprovalService;
use App\Services\PendingWorkItem;
use App\Services\PendingWorkService;
use App\Services\TicketService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ShieldPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ShieldPermissionSeeder::class]);
    Filament::setCurrentPanel(Filament::getPanel('soporte'));
    Notification::fake();
    Queue::fake();
    Storage::fake('local');

    $this->department = Department::factory()->create(['can_access_inventory' => true]);
    $this->otherDepartment = Department::factory()->create(['can_access_inventory' => true]);

    $this->agent = User::factory()->create(['name' => 'Ana Agente', 'department_id' => $this->department->id]);
    $this->agent->assignRole('agente_soporte');

    $this->technician = User::factory()->create(['name' => 'Tomás Técnico', 'department_id' => $this->department->id]);
    $this->technician->assignRole('tecnico_campo');

    $this->foreignAgent = User::factory()->create(['name' => 'Fernando Foráneo', 'department_id' => $this->otherDepartment->id]);
    $this->foreignAgent->assignRole('agente_soporte');

    $this->supervisor = User::factory()->create(['name' => 'Sara Supervisora', 'department_id' => $this->department->id]);
    $this->supervisor->assignRole('supervisor_soporte');

    $this->otherSupervisor = User::factory()->create(['name' => 'Otto Supervisor', 'department_id' => $this->otherDepartment->id]);
    $this->otherSupervisor->assignRole('supervisor_soporte');

    $this->asset = Asset::factory()->create(['type' => 'laptop', 'asset_tag' => 'CFP-LAP-001', 'department_id' => $this->department->id]);
    $this->service = app(PendingWorkService::class);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function pendingTicket(User $agent, array $attributes = []): Ticket
{
    return Ticket::factory()->create([
        'assigned_to_id' => $agent->id,
        'department_id' => $agent->department_id,
        'status' => TicketStatus::EnProgreso,
        'first_responded_at' => now()->subDay(),
        'resolution_due_at' => now()->addDays(3),
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function pendingMaintenance(User $agent, Asset $asset, array $attributes = []): ScheduledMaintenance
{
    return ScheduledMaintenance::factory()->create([
        'asset_id' => $asset->id,
        'agent_id' => $agent->id,
        'scheduled_at' => now()->addDays(10)->startOfDay(),
        'status' => MaintenanceStatus::Pendiente,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function pendingTask(User $agent, User $creator, array $attributes = []): Task
{
    return Task::factory()->create([
        'assigned_to_id' => $agent->id,
        'created_by_id' => $creator->id,
        'department_id' => $agent->department_id,
        'due_at' => now()->addDays(5),
        ...$attributes,
    ]);
}

describe('PendingWorkService', function () {
    it('agrega los cuatro tipos y los ordena devuelto > vencido > fecha límite > sin fecha', function () {
        $kb = KbArticle::factory()->create(['author_id' => $this->agent->id, 'department_id' => $this->department->id]);
        $laterTicket = pendingTicket($this->agent, ['subject' => 'Ticket con plazo amplio', 'resolution_due_at' => now()->addDays(4)]);
        $maintenance = pendingMaintenance($this->agent, $this->asset, ['scheduled_at' => now()->addDay()->startOfDay()]);
        $overdueTicket = pendingTicket($this->agent, ['subject' => 'Ticket vencido', 'resolution_due_at' => now()->subHours(2)]);
        $returnedTask = pendingTask($this->agent, $this->supervisor, [
            'status' => TaskStatus::EnProgreso,
            'due_at' => now()->addDays(6),
            'rejected_at' => now(),
            'rejection_reason' => 'Falta la foto del equipo',
        ]);

        pendingTicket($this->technician, ['subject' => 'Ticket de otra persona']);
        KbArticle::factory()->create(['author_id' => $this->agent->id, 'status' => 'published']);

        $items = $this->service->itemsFor($this->agent);

        expect($items->map(fn (PendingWorkItem $item): string => $item->key())->all())->toBe([
            "task-{$returnedTask->id}",
            "ticket-{$overdueTicket->id}",
            "maintenance-{$maintenance->id}",
            "ticket-{$laterTicket->id}",
            "kb-{$kb->id}",
        ]);

        $task = $items->first();
        expect($task->isReturned)->toBeTrue()
            ->and($task->returnReason)->toBe('Falta la foto del equipo')
            ->and(collect($task->conditions)->pluck('label'))->toContain('Devuelto: Falta la foto del equipo')
            ->and($items->get(1)->isOverdue)->toBeTrue()
            ->and($items->get(1)->deadlineLabel)->toBe('Resolución')
            ->and($items->get(2)->reference)->toBe('CFP-LAP-001')
            ->and($items->get(2)->isDueSoon)->toBeTrue()
            ->and($items->last()->deadline)->toBeNull();
    });

    it('usa la primera respuesta como fecha límite cuando el ticket aún no la tiene', function () {
        $ticket = pendingTicket($this->agent, [
            'first_responded_at' => null,
            'first_response_due_at' => now()->addHours(3),
            'resolution_due_at' => now()->addDays(2),
        ]);

        $item = $this->service->itemsFor($this->agent)->first();

        expect($item->id)->toBe($ticket->id)
            ->and($item->deadlineLabel)->toBe('Primera respuesta')
            ->and($item->isDueSoon)->toBeTrue()
            ->and(collect($item->conditions)->pluck('label'))->toContain('Sin primera respuesta');
    });

    it('marca como devuelto el ticket rechazado por el coordinador con su motivo', function () {
        $ticket = pendingTicket($this->agent, [
            'status' => TicketStatus::PorAprobar,
            'resolution_submitted_at' => now(),
            'resolution_submitted_by_id' => $this->agent->id,
        ]);

        app(TicketService::class)->rejectResolution($ticket, $this->supervisor, 'Falta confirmar con el usuario');

        $item = $this->service->itemsFor($this->agent)->first();

        expect($item->isReturned)->toBeTrue()
            ->and($item->returnReason)->toBe('Falta confirmar con el usuario')
            ->and($this->service->summaryFor($this->agent)['returned'])->toBe(1);
    });

    it('cuenta bien el resumen y coincide con la lista', function () {
        pendingTicket($this->agent, ['resolution_due_at' => now()->subHour()]);
        pendingTicket($this->agent, [
            'status' => TicketStatus::PorAprobar,
            'resolution_due_at' => now()->subHour(),
            'resolution_submitted_at' => now(),
            'resolution_submitted_by_id' => $this->agent->id,
        ]);
        $paused = pendingTicket($this->agent, [
            'status' => TicketStatus::PendienteCliente,
            'paused_at' => now(),
            'resolution_due_at' => now()->subHour(),
        ]);
        pendingMaintenance($this->agent, $this->asset, ['scheduled_at' => now()->subDays(3)->startOfDay()]);
        pendingMaintenance($this->agent, $this->asset, [
            'rejected_at' => now(),
            'rejection_reason' => 'Falta evidencia',
        ]);
        pendingTask($this->agent, $this->supervisor, ['due_at' => now()->addHours(10)]);
        KbArticle::factory()->create(['author_id' => $this->agent->id, 'pending_review_at' => now()]);
        KbArticle::factory()->create(['author_id' => $this->agent->id]);

        pendingTicket($this->technician, ['resolution_due_at' => now()->subDay()]);

        $summary = $this->service->summaryFor($this->agent);
        $items = $this->service->itemsFor($this->agent);

        expect($summary)->toBe([
            'overdue' => 2,
            'due_soon' => 1,
            'awaiting' => 2,
            'returned' => 1,
            'total' => 8,
        ])
            ->and($items)->toHaveCount(8)
            ->and($items->where('isOverdue', true))->toHaveCount(2)
            ->and($items->where('isDueSoon', true))->toHaveCount(1)
            ->and($items->where('isAwaitingApproval', true))->toHaveCount(2)
            ->and($items->where('isReturned', true))->toHaveCount(1);

        $pausedItem = $items->first(fn (PendingWorkItem $item): bool => $item->key() === "ticket-{$paused->id}");
        expect(collect($pausedItem->conditions)->pluck('label'))->toContain('SLA pausado: esperando al cliente');
    });

    it('calcula el % a tiempo de los últimos 30 días por agente', function () {
        pendingTicket($this->agent, ['status' => TicketStatus::Resuelto, 'resolved_at' => now()->subDays(2), 'resolution_breached' => false]);
        pendingTicket($this->agent, ['status' => TicketStatus::Resuelto, 'resolved_at' => now()->subDays(2), 'resolution_breached' => true]);
        pendingTicket($this->agent, ['status' => TicketStatus::Resuelto, 'resolved_at' => now()->subDays(40), 'resolution_breached' => false]);
        pendingMaintenance($this->agent, $this->asset, [
            'status' => MaintenanceStatus::Cumplido,
            'scheduled_at' => now()->subDays(5)->startOfDay(),
            'completed_at' => now()->subDays(5)->setTime(15, 0),
        ]);
        pendingTask($this->agent, $this->supervisor, [
            'status' => TaskStatus::Completada,
            'due_at' => now()->subDays(4),
            'completed_at' => now()->subDays(3),
        ]);

        $row = $this->service->teamOverview($this->supervisor)
            ->first(fn (array $row): bool => $row['user']->is($this->agent));

        expect($row['completed'])->toBe(4)
            ->and($row['on_time'])->toBe(2)
            ->and($row['on_time_percent'])->toBe(50);
    });
});

describe('Mis pendientes', function () {
    it('muestra al agente sus pendientes y no los de otra persona', function () {
        pendingTicket($this->agent, ['subject' => 'Impresora del piso 3 sin conexión']);
        pendingTask($this->agent, $this->supervisor, ['title' => 'Inventariar portátiles de bodega']);
        pendingTicket($this->technician, ['subject' => 'Ticket ajeno del técnico']);

        $this->actingAs($this->agent);

        Livewire::test(MyPendingWork::class)
            ->assertOk()
            ->assertSee('Impresora del piso 3 sin conexión')
            ->assertSee('Inventariar portátiles de bodega')
            ->assertDontSee('Ticket ajeno del técnico')
            ->call('setType', PendingWorkItem::TYPE_TASK)
            ->assertSee('Inventariar portátiles de bodega')
            ->assertDontSee('Impresora del piso 3 sin conexión');
    });

    it('muestra el estado vacío cuando no hay pendientes', function () {
        $this->actingAs($this->agent);

        Livewire::test(MyPendingWork::class)
            ->assertOk()
            ->assertSee('Todo al día');
    });

    it('el badge de navegación muestra los vencidos', function () {
        pendingTicket($this->agent, ['resolution_due_at' => now()->subHour()]);
        pendingTicket($this->agent);

        $this->actingAs($this->agent);

        expect(MyPendingWork::getNavigationBadge())->toBe('1')
            ->and(MyPendingWork::getNavigationBadgeColor())->toBe('danger');
    });
});

describe('Pendientes del equipo', function () {
    beforeEach(function () {
        $this->awaitingTicket = pendingTicket($this->agent, [
            'subject' => 'Resolución por aprobar del depto',
            'status' => TicketStatus::PorAprobar,
            'resolution_submitted_at' => now()->subHours(3),
            'resolution_submitted_by_id' => $this->agent->id,
        ]);

        $this->foreignAwaitingTicket = pendingTicket($this->foreignAgent, [
            'subject' => 'Resolución de otro departamento',
            'status' => TicketStatus::PorAprobar,
            'resolution_submitted_at' => now()->subHours(2),
            'resolution_submitted_by_id' => $this->foreignAgent->id,
        ]);

        $this->awaitingTask = pendingTask($this->technician, $this->supervisor, [
            'title' => 'Tarea entregada por el técnico',
            'status' => TaskStatus::PorAprobar,
            'submitted_at' => now()->subHour(),
            'progress_percent' => 100,
        ]);

        $this->awaitingMaintenance = pendingMaintenance($this->agent, $this->asset);
        app(MaintenanceApprovalService::class)->submit($this->awaitingMaintenance, $this->agent);
        $this->awaitingMaintenance->refresh();
    });

    it('un agente no puede entrar', function () {
        $this->actingAs($this->agent);

        Livewire::test(TeamPendingWork::class)->assertForbidden();

        expect(TeamPendingWork::canAccess())->toBeFalse()
            ->and(TeamPendingWork::shouldRegisterNavigation())->toBeFalse();
    });

    it('el supervisor ve solo los agentes de su departamento y la bandeja con lo que puede aprobar', function () {
        $this->actingAs($this->supervisor);

        $queueKeys = $this->service->approvalQueueFor($this->supervisor)->map->key()->all();

        expect($queueKeys)->toEqualCanonicalizing([
            "ticket-{$this->awaitingTicket->id}",
            "task-{$this->awaitingTask->id}",
            "maintenance-{$this->awaitingMaintenance->id}",
        ])
            ->and(TeamPendingWork::getNavigationBadge())->toBe('3');

        Livewire::test(TeamPendingWork::class)
            ->assertOk()
            ->assertSee('Ana Agente')
            ->assertSee('Tomás Técnico')
            ->assertDontSee('Fernando Foráneo')
            ->assertSee('Resolución por aprobar del depto')
            ->assertSee('Tarea entregada por el técnico')
            ->assertSee('CFP-LAP-001')
            ->assertDontSee('Resolución de otro departamento');
    });

    it('el admin ve todos los agentes y puede filtrar por departamento', function () {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Livewire::test(TeamPendingWork::class)
            ->assertSee('Ana Agente')
            ->assertSee('Fernando Foráneo')
            ->assertSee('Resolución de otro departamento')
            ->set('department', $this->department->id)
            ->assertSee('Ana Agente')
            ->assertDontSee('Fernando Foráneo')
            ->assertDontSee('Resolución de otro departamento');
    });

    it('aprueba desde la bandeja un ticket, un mantenimiento y una tarea', function () {
        $this->actingAs($this->supervisor);

        Livewire::test(TeamPendingWork::class)
            ->callAction('approveItem', arguments: ['type' => PendingWorkItem::TYPE_TICKET, 'id' => $this->awaitingTicket->id])
            ->assertNotified('Entrega aprobada')
            ->callAction('approveItem', arguments: ['type' => PendingWorkItem::TYPE_MAINTENANCE, 'id' => $this->awaitingMaintenance->id])
            ->callAction('approveItem', arguments: ['type' => PendingWorkItem::TYPE_TASK, 'id' => $this->awaitingTask->id])
            ->assertDontSee('Resolución por aprobar del depto');

        expect($this->awaitingTicket->refresh()->status)->toBe(TicketStatus::Resuelto)
            ->and($this->awaitingMaintenance->refresh()->status)->toBe(MaintenanceStatus::Cumplido)
            ->and($this->awaitingTask->refresh()->status)->toBe(TaskStatus::Completada)
            ->and($this->awaitingTask->approved_by_id)->toBe($this->supervisor->id);
    });

    it('devolver exige motivo y con motivo regresa la entrega', function () {
        $this->actingAs($this->supervisor);

        Livewire::test(TeamPendingWork::class)
            ->callAction('rejectItem', data: ['reason' => ''], arguments: ['type' => PendingWorkItem::TYPE_TASK, 'id' => $this->awaitingTask->id])
            ->assertHasActionErrors(['reason' => 'required']);

        expect($this->awaitingTask->refresh()->status)->toBe(TaskStatus::PorAprobar);

        Livewire::test(TeamPendingWork::class)
            ->callAction('rejectItem', data: ['reason' => 'abc'], arguments: ['type' => PendingWorkItem::TYPE_TASK, 'id' => $this->awaitingTask->id])
            ->assertHasActionErrors(['reason' => 'min']);

        expect($this->awaitingTask->refresh()->status)->toBe(TaskStatus::PorAprobar);

        Livewire::test(TeamPendingWork::class)
            ->callAction('rejectItem', data: ['reason' => 'Falta el acta firmada'], arguments: ['type' => PendingWorkItem::TYPE_TASK, 'id' => $this->awaitingTask->id])
            ->assertHasNoActionErrors()
            ->assertNotified('Entrega devuelta');

        expect($this->awaitingTask->refresh()->status)->toBe(TaskStatus::EnProgreso)
            ->and($this->awaitingTask->rejection_reason)->toBe('Falta el acta firmada');
    });

    it('un supervisor de otro departamento no puede aprobar ni devolver con un id ajeno', function () {
        $this->actingAs($this->otherSupervisor);

        Livewire::test(TeamPendingWork::class)
            ->callAction('approveItem', arguments: ['type' => PendingWorkItem::TYPE_TICKET, 'id' => $this->awaitingTicket->id])
            ->assertNotified('No se pudo aprobar')
            ->callAction('approveItem', arguments: ['type' => PendingWorkItem::TYPE_MAINTENANCE, 'id' => $this->awaitingMaintenance->id])
            ->callAction('approveItem', arguments: ['type' => PendingWorkItem::TYPE_TASK, 'id' => $this->awaitingTask->id])
            ->callAction('rejectItem', data: ['reason' => 'Intento fuera de alcance'], arguments: ['type' => PendingWorkItem::TYPE_TASK, 'id' => $this->awaitingTask->id])
            ->assertNotified('No se pudo devolver');

        expect($this->awaitingTicket->refresh()->status)->toBe(TicketStatus::PorAprobar)
            ->and($this->awaitingMaintenance->refresh()->status)->toBe(MaintenanceStatus::PorAprobar)
            ->and($this->awaitingTask->refresh()->status)->toBe(TaskStatus::PorAprobar)
            ->and($this->awaitingTask->rejection_reason)->toBeNull();
    });

    it('?agent= muestra el detalle solo si la persona está en el alcance del coordinador', function () {
        pendingTicket($this->agent, ['subject' => 'Pendiente visible de Ana']);
        pendingTicket($this->foreignAgent, ['subject' => 'Pendiente secreto de Fernando']);

        $this->actingAs($this->supervisor);

        Livewire::withQueryParams(['agent' => $this->agent->id])
            ->test(TeamPendingWork::class)
            ->assertSee('Pendientes de Ana Agente')
            ->assertSee('Pendiente visible de Ana');

        Livewire::withQueryParams(['agent' => $this->foreignAgent->id])
            ->test(TeamPendingWork::class)
            ->assertDontSee('Pendiente secreto de Fernando')
            ->assertDontSee('Pendientes de Fernando Foráneo')
            ->assertSee('no está en tu equipo');

        Livewire::test(TeamPendingWork::class)
            ->call('showAgent', $this->foreignAgent->id)
            ->assertDontSee('Pendiente secreto de Fernando');
    });
});

it('el enlace "Abrir" del detalle del agente funciona aunque el activo, ticket o tarea sean de otro departamento', function () {
    $foreignAsset = Asset::factory()->create(['type' => 'laptop', 'department_id' => $this->otherDepartment->id]);
    $orphanAsset = Asset::factory()->create(['type' => 'laptop', 'department_id' => null]);

    foreach ([$foreignAsset, $orphanAsset] as $asset) {
        ScheduledMaintenance::factory()->create([
            'asset_id' => $asset->id,
            'agent_id' => $this->agent->id,
            'status' => MaintenanceStatus::Pendiente,
            'scheduled_at' => now()->addWeek()->toDateString(),
        ]);
    }

    pendingTicket($this->agent, ['department_id' => $this->otherDepartment->id]);
    Task::factory()->create([
        'assigned_to_id' => $this->agent->id,
        'department_id' => $this->otherDepartment->id,
        'status' => TaskStatus::Pendiente,
    ]);

    $this->actingAs($this->supervisor);

    $items = $this->service->itemsFor($this->agent);

    expect($items)->not->toBeEmpty();

    foreach ($items as $item) {
        $this->get($item->url)->assertOk();
    }
});
