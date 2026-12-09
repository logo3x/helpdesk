<?php

use App\Filament\Resources\WorkFields\Pages\CreateWorkField;
use App\Filament\Resources\WorkFields\Pages\ListWorkFields;
use App\Filament\Soporte\Resources\Tickets\Pages\ListTickets;
use App\Livewire\Portal\CreateTicket;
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

it('en el portal pide zona y campo si el perfil no los tiene y los guarda en el perfil', function () {
    $requester = ($this->makeUser)('usuario_final');

    Livewire::actingAs($requester)
        ->test(CreateTicket::class)
        ->assertSee('¿Dónde trabajas?')
        ->set('subject', 'No abre el correo')
        ->set('description', 'Desde esta mañana no abre Outlook.')
        ->call('save')
        ->assertHasErrors(['requester_zone' => 'required'])
        ->set('requester_zone', 'Zona 3')
        ->set('requester_field', 'SAN MARTIN')
        ->call('save')
        ->assertHasErrors(['requester_field'])
        ->set('requester_field', 'PORE')
        ->call('save')
        ->assertHasNoErrors();

    $ticket = Ticket::sole();

    expect($ticket->requester_zone)->toBe('Zona 3')
        ->and($ticket->requester_field)->toBe('PORE')
        ->and($requester->fresh()->management_area)->toBe('Zona 3')
        ->and($requester->fresh()->field)->toBe('PORE');
});

it('en el portal no pide nada si el perfil ya tiene zona y campo', function () {
    $requester = ($this->makeUser)('usuario_final', ['management_area' => 'Zona 1', 'field' => 'SAN MARTIN']);

    Livewire::actingAs($requester)
        ->test(CreateTicket::class)
        ->assertDontSee('¿Dónde trabajas?')
        ->assertSee('SAN MARTIN')
        ->set('subject', 'No abre el correo')
        ->set('description', 'Desde esta mañana no abre Outlook.')
        ->call('save')
        ->assertHasNoErrors();

    expect(Ticket::sole()->only(['requester_zone', 'requester_field']))
        ->toBe(['requester_zone' => 'Zona 1', 'requester_field' => 'SAN MARTIN']);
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
