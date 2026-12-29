<?php

use App\Filament\Resources\WorkFields\Pages\CreateWorkField;
use App\Filament\Resources\WorkFields\Pages\ListWorkFields;
use App\Filament\Soporte\Resources\Tickets\Pages\ListTickets;
use App\Livewire\Portal\CreateTicket;
use App\Models\Asset;
use App\Models\Department;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkField;
use App\Notifications\TicketAssignedNotification;
use App\Services\TicketService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ShieldPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ShieldPermissionSeeder::class]);
    Notification::fake();

    $this->department = Department::factory()->create();
    $this->project = Project::create(['code' => '499015105', 'name' => 'PERENCO CARUPANA', 'is_active' => true]);
    $this->pore = WorkField::factory()->create(['name' => 'PORE', 'management_area' => 'Zona 3', 'project_id' => $this->project->id]);
    WorkField::factory()->create(['name' => 'SAN MARTIN', 'management_area' => 'Zona 1']);

    $this->makeUser = function (string $role, array $attributes = []): User {
        $user = User::factory()->create(['department_id' => $this->department->id, ...$attributes]);
        $user->assignRole($role);

        return $user;
    };
});

it('guarda en el ticket la zona y el campo del perfil del solicitante', function () {
    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 3', 'field' => 'PORE']);

    $ticket = app(TicketService::class)->create($requester, [
        'subject' => 'No abre el correo',
        'description' => 'Desde esta mañana no abre Outlook.',
        'department_id' => $this->department->id,
    ]);

    expect($ticket->requester_zone)->toBe('Zona 3')
        ->and($ticket->requester_field)->toBe('PORE')
        ->and($ticket->requesterLocationLabel())->toBe('Zona 3 · Campo PORE')
        ->and($ticket->requesterContractLabel())->toBe('499015105 · PERENCO CARUPANA');
});

it('en el portal exige zona y contrato si el perfil no los tiene y los guarda en el perfil', function () {
    $requester = ($this->makeUser)('usuario_final');

    Livewire::actingAs($requester)
        ->test(CreateTicket::class)
        ->assertSee('¿Dónde trabajas?')
        ->set('subject', 'No abre el correo')
        ->set('description', 'Desde esta mañana no abre Outlook.')
        ->call('save')
        ->assertHasErrors(['requester_zone' => 'required', 'requester_project_id' => 'required'])
        ->set('requester_zone', 'Zona 3')
        ->set('requester_field', 'PORE')
        ->assertSet('requester_project_id', $this->project->id)
        ->call('save')
        ->assertHasNoErrors();

    $ticket = Ticket::sole();
    $requester->refresh();

    expect($ticket->requester_zone)->toBe('Zona 3')
        ->and($ticket->requester_field)->toBe('PORE')
        ->and($ticket->requester_project_id)->toBe($this->project->id)
        ->and($requester->management_area)->toBe('Zona 3')
        ->and($requester->project_id)->toBe($this->project->id);
});

it('en el portal el campo es opcional pero la zona y el contrato no', function () {
    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 1']);

    Livewire::actingAs($requester)
        ->test(CreateTicket::class)
        ->assertSee('¿Dónde trabajas?')
        ->set('subject', 'No abre el correo')
        ->set('description', 'Desde esta mañana no abre Outlook.')
        ->call('save')
        ->assertHasErrors(['requester_project_id' => 'required'])
        ->assertHasNoErrors(['requester_zone', 'requester_field'])
        ->set('requester_project_id', $this->project->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(Ticket::sole()->requester_project_id)->toBe($this->project->id);
});

it('en el portal no pide nada si el perfil ya tiene zona y contrato', function () {
    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 1', 'field' => 'SAN MARTIN', 'project_id' => $this->project->id]);

    Livewire::actingAs($requester)
        ->test(CreateTicket::class)
        ->assertDontSee('¿Dónde trabajas?')
        ->assertSee('PERENCO CARUPANA')
        ->set('subject', 'No abre el correo')
        ->set('description', 'Desde esta mañana no abre Outlook.')
        ->call('save')
        ->assertHasNoErrors();

    expect(Ticket::sole()->only(['requester_zone', 'requester_field', 'requester_project_id']))
        ->toBe(['requester_zone' => 'Zona 1', 'requester_field' => 'SAN MARTIN', 'requester_project_id' => $this->project->id]);
});

it('asigna al agente del contrato del solicitante antes que al de la zona', function () {
    ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 3']);
    $contractAgent = ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 5']);
    $contractAgent->attendedProjects()->attach($this->project);

    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 3', 'project_id' => $this->project->id]);

    $ticket = app(TicketService::class)->create($requester, [
        'subject' => 'Sin red',
        'description' => 'No hay red en la oficina.',
        'department_id' => $this->department->id,
    ]);

    expect($ticket->fresh()->assigned_to_id)->toBe($contractAgent->id);
    Notification::assertSentTo($contractAgent, TicketAssignedNotification::class);
});

it('si el contrato no tiene agente, asigna por zona; el contrato puede salir de los equipos asignados', function () {
    $zoneAgent = ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 3']);
    $otherProject = Project::create(['code' => '62010905100', 'name' => 'GRANTIERRA VMM', 'is_active' => true]);
    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 3']);
    Asset::factory()->create(['user_id' => $requester->id, 'project_id' => $otherProject->id]);

    $ticket = app(TicketService::class)->create($requester, [
        'subject' => 'Sin red',
        'description' => 'No hay red en la oficina.',
        'department_id' => $this->department->id,
    ]);

    expect($ticket->fresh()->requester_project_id)->toBe($otherProject->id)
        ->and($ticket->fresh()->assigned_to_id)->toBe($zoneAgent->id);
});

it('avisa al nuevo responsable cuando el coordinador reasigna desde cualquier lado, menos si se asigna a sí mismo', function () {
    $coordinator = ($this->makeUser)('supervisor_soporte');
    $agent = ($this->makeUser)('agente_soporte');
    $ticket = Ticket::factory()->create(['department_id' => $this->department->id]);

    $this->actingAs($coordinator);
    $ticket->update(['assigned_to_id' => $agent->id]);

    Notification::assertSentToTimes($agent, TicketAssignedNotification::class, 1);

    $ticket->update(['assigned_to_id' => $coordinator->id]);

    Notification::assertNotSentTo($coordinator, TicketAssignedNotification::class);
});

it('el panel de soporte refresca la campanita al volver a la pestaña', function () {
    $this->actingAs(($this->makeUser)('agente_soporte'))
        ->get('/soporte')
        ->assertOk()
        ->assertSee('databaseNotificationsSent', escape: false);
});

it('asigna el ticket al agente de la zona con menos tickets abiertos', function () {
    $busyAgent = ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 3']);
    $freeAgent = ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 3']);
    ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 1']);
    ($this->makeUser)('supervisor_soporte', ['management_area' => 'Zona 3']);
    $otherDepartmentAgent = User::factory()->create(['management_area' => 'Zona 3', 'department_id' => Department::factory()->create()->id]);
    $otherDepartmentAgent->assignRole('agente_soporte');

    Ticket::factory()->count(2)->create(['assigned_to_id' => $busyAgent->id, 'department_id' => $this->department->id]);

    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 3', 'field' => 'PORE']);

    $ticket = app(TicketService::class)->create($requester, [
        'subject' => 'Impresora sin conexión',
        'description' => 'La impresora del piso no imprime.',
        'department_id' => $this->department->id,
    ]);

    expect($ticket->fresh()->assigned_to_id)->toBe($freeAgent->id);

    Notification::assertSentTo($freeAgent, TicketAssignedNotification::class, function (TicketAssignedNotification $notification) use ($freeAgent): bool {
        $mail = implode("\n", $notification->toMail($freeAgent)->introLines);

        return str_contains($mail, 'Zona y campo: Zona 3 · Campo PORE')
            && str_contains($mail, 'Contrato: 499015105 · PERENCO CARUPANA')
            && str_contains($notification->toDatabase($freeAgent)['body'], 'Zona 3 · Campo PORE');
    });
});

it('deja el ticket sin asignar si no hay agente de la zona o la asignación está apagada', function () {
    ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 1']);
    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 3', 'field' => 'PORE']);
    $payload = ['subject' => 'Sin red', 'description' => 'No hay red en la oficina.', 'department_id' => $this->department->id];

    expect(app(TicketService::class)->create($requester, $payload)->fresh()->assigned_to_id)->toBeNull();

    ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 3']);
    config(['tickets.zone_assignment.enabled' => false]);

    expect(app(TicketService::class)->create($requester, $payload)->fresh()->assigned_to_id)->toBeNull();
});

it('los agentes filtran la lista de tickets por zona o por "De mi zona"', function () {
    Filament::setCurrentPanel(Filament::getPanel('soporte'));
    $agent = ($this->makeUser)('agente_soporte', ['management_area' => 'Zona 3']);

    $zone3 = Ticket::factory()->create(['department_id' => $this->department->id, 'assigned_to_id' => $agent->id, 'requester_zone' => 'Zona 3', 'requester_field' => 'PORE']);
    $zone1 = Ticket::factory()->create(['department_id' => $this->department->id, 'assigned_to_id' => $agent->id, 'requester_zone' => 'Zona 1', 'requester_field' => 'SAN MARTIN']);

    Livewire::actingAs($agent)
        ->test(ListTickets::class)
        ->removeTableFilters()
        ->assertCanSeeTableRecords([$zone3, $zone1])
        ->filterTable('my_zone')
        ->assertCanSeeTableRecords([$zone3])
        ->assertCanNotSeeTableRecords([$zone1])
        ->removeTableFilters()
        ->filterTable('requester_zone', ['Zona 1'])
        ->assertCanSeeTableRecords([$zone1])
        ->assertCanNotSeeTableRecords([$zone3]);
});

it('el administrador gestiona el catálogo de campos', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $admin = ($this->makeUser)('super_admin');

    Livewire::actingAs($admin)
        ->test(ListWorkFields::class)
        ->assertCanSeeTableRecords([$this->pore]);

    Livewire::actingAs($admin)
        ->test(CreateWorkField::class)
        ->fillForm(['name' => '  CASTILLA  ', 'management_area' => 'Zona 2', 'project_id' => $this->project->id])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(WorkField::where('name', 'CASTILLA')->first())
        ->management_area->value->toBe('Zona 2')
        ->project_id->toBe($this->project->id);
});
