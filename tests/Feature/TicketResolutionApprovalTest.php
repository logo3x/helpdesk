<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Soporte\Resources\Tickets\Pages\ViewTicket;
use App\Jobs\AutoCloseTicketsJob;
use App\Models\Department;
use App\Models\EscalationLog;
use App\Models\SlaConfig;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketResolutionReviewedNotification;
use App\Notifications\TicketResolutionSubmittedNotification;
use App\Notifications\TicketResolvedNotification;
use App\Services\SlaService;
use App\Services\TicketService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ShieldPermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ShieldPermissionSeeder::class]);
    Notification::fake();
    Queue::fake();
    config(['tickets.resolution_approval.enabled' => true]);

    $this->department = Department::factory()->create();

    $this->agent = User::factory()->create(['department_id' => $this->department->id]);
    $this->agent->assignRole('agente_soporte');

    $this->supervisor = User::factory()->create(['department_id' => $this->department->id]);
    $this->supervisor->assignRole('supervisor_soporte');

    $this->requester = User::factory()->create();

    $this->ticket = Ticket::factory()->create([
        'requester_id' => $this->requester->id,
        'assigned_to_id' => $this->agent->id,
        'department_id' => $this->department->id,
        'status' => TicketStatus::EnProgreso,
        'first_responded_at' => now(),
    ]);

    $this->service = app(TicketService::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('deja el ticket Por aprobar cuando lo resuelve un agente y avisa solo al coordinador', function () {
    $this->service->resolve($this->ticket, $this->agent);

    $ticket = $this->ticket->fresh();

    expect($ticket->status)->toBe(TicketStatus::PorAprobar)
        ->and($ticket->status->isOpen())->toBeTrue()
        ->and($ticket->resolved_at)->toBeNull()
        ->and($ticket->resolution_submitted_at)->not->toBeNull()
        ->and($ticket->resolution_submitted_by_id)->toBe($this->agent->id);

    Notification::assertNotSentTo($this->requester, TicketResolvedNotification::class);
    Notification::assertSentTo($this->supervisor, TicketResolutionSubmittedNotification::class);

    $event = TicketComment::where('ticket_id', $ticket->id)->where('event_type', 'resolution_submitted')->first();
    expect($event)->not->toBeNull()
        ->and($event->is_private)->toBeTrue()
        ->and($event->is_system_event)->toBeTrue();
});

it('usa al usuario autenticado como actor por defecto', function () {
    $this->actingAs($this->agent);

    $this->service->resolve($this->ticket);

    expect($this->ticket->fresh()->status)->toBe(TicketStatus::PorAprobar);
});

it('avisa a los administradores si el departamento no tiene coordinador', function () {
    $this->supervisor->delete();
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->service->resolve($this->ticket, $this->agent);

    Notification::assertSentTo($admin, TicketResolutionSubmittedNotification::class);
});

it('resuelve directo cuando lo hace el coordinador', function () {
    $this->service->resolve($this->ticket, $this->supervisor);

    $ticket = $this->ticket->fresh();

    expect($ticket->status)->toBe(TicketStatus::Resuelto)
        ->and($ticket->resolved_at)->not->toBeNull();

    Notification::assertSentTo($this->requester, TicketResolvedNotification::class);
    Notification::assertNothingSentTo($this->supervisor);
});

it('con la aprobación desactivada el agente resuelve directo', function () {
    config(['tickets.resolution_approval.enabled' => false]);

    $this->service->resolve($this->ticket, $this->agent);

    expect($this->ticket->fresh()->status)->toBe(TicketStatus::Resuelto);
    Notification::assertSentTo($this->requester, TicketResolvedNotification::class);
    Notification::assertNotSentTo($this->supervisor, TicketResolutionSubmittedNotification::class);
});

it('al aprobar pasa a Resuelto con resolved_at igual a la entrega y avisa al solicitante y al agente', function () {
    Carbon::setTestNow('2026-04-14 10:00:00');
    $this->service->resolve($this->ticket, $this->agent);

    Carbon::setTestNow('2026-04-14 15:00:00');
    $this->service->approveResolution($this->ticket->fresh(), $this->supervisor);

    $ticket = $this->ticket->fresh();

    expect($ticket->status)->toBe(TicketStatus::Resuelto)
        ->and($ticket->resolved_at->toDateTimeString())->toBe('2026-04-14 10:00:00')
        ->and($ticket->resolution_approved_at->toDateTimeString())->toBe('2026-04-14 15:00:00')
        ->and($ticket->resolution_approved_by_id)->toBe($this->supervisor->id);

    Notification::assertSentTo($this->requester, TicketResolvedNotification::class);
    Notification::assertSentTo(
        $this->agent,
        TicketResolutionReviewedNotification::class,
        fn (TicketResolutionReviewedNotification $n): bool => $n->approved,
    );

    expect(TicketComment::where('ticket_id', $ticket->id)->where('event_type', 'resolution_approved')->exists())->toBeTrue();
});

it('un coordinador de otro departamento no puede aprobar', function () {
    $this->service->resolve($this->ticket, $this->agent);

    $otherSupervisor = User::factory()->create(['department_id' => Department::factory()->create()->id]);
    $otherSupervisor->assignRole('supervisor_soporte');

    $ticket = $this->ticket->fresh();

    expect($this->service->canApproveResolution($otherSupervisor, $ticket))->toBeFalse()
        ->and($this->service->canApproveResolution($this->agent, $ticket))->toBeFalse()
        ->and($this->service->canApproveResolution($this->supervisor, $ticket))->toBeTrue();

    $this->service->approveResolution($ticket, $otherSupervisor);
})->throws(AuthorizationException::class);

it('el administrador puede aprobar tickets de cualquier departamento', function () {
    $this->service->resolve($this->ticket, $this->agent);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->service->approveResolution($this->ticket->fresh(), $admin);

    expect($this->ticket->fresh()->status)->toBe(TicketStatus::Resuelto);
});

it('devolver exige motivo', function () {
    $this->service->resolve($this->ticket, $this->agent);

    $this->service->rejectResolution($this->ticket->fresh(), $this->supervisor, 'no');
})->throws(ValidationException::class);

it('al devolver vuelve a En progreso, avisa al agente y no cuenta la espera contra el SLA', function () {
    Carbon::setTestNow('2026-04-14 10:00:00');
    $this->service->resolve($this->ticket, $this->agent);

    Carbon::setTestNow('2026-04-14 12:00:00');
    $this->service->rejectResolution($this->ticket->fresh(), $this->supervisor, 'Falta confirmar con el usuario.');

    $ticket = $this->ticket->fresh();

    expect($ticket->status)->toBe(TicketStatus::EnProgreso)
        ->and($ticket->paused_minutes)->toBe(120)
        ->and($ticket->resolution_submitted_at)->toBeNull()
        ->and($ticket->resolution_submitted_by_id)->toBeNull()
        ->and($ticket->resolution_rejected_count)->toBe(1);

    Notification::assertSentTo(
        $this->agent,
        TicketResolutionReviewedNotification::class,
        fn (TicketResolutionReviewedNotification $n): bool => ! $n->approved && $n->reason === 'Falta confirmar con el usuario.',
    );
    Notification::assertNotSentTo($this->requester, TicketResolvedNotification::class);

    $event = TicketComment::where('ticket_id', $ticket->id)->where('event_type', 'resolution_rejected')->first();
    expect($event->is_private)->toBeTrue()
        ->and($event->body)->toContain('Falta confirmar con el usuario.');
});

it('un ticket Por aprobar no genera escalaciones aunque pase el tiempo', function () {
    Carbon::setTestNow('2026-04-14 08:00:00');

    $sla = SlaConfig::create([
        'department_id' => $this->department->id,
        'priority' => TicketPriority::Media->value,
        'first_response_minutes' => 100,
        'resolution_minutes' => 200,
        'is_active' => true,
    ]);

    $this->ticket->forceFill([
        'sla_config_id' => $sla->id,
        'priority' => TicketPriority::Media,
        'created_at' => now(),
        'first_responded_at' => now(),
        'first_response_due_at' => now()->addMinutes(100),
        'resolution_due_at' => now()->addMinutes(200),
    ])->save();

    Carbon::setTestNow('2026-04-14 09:00:00');
    $this->service->resolve($this->ticket->fresh(), $this->agent);

    Carbon::setTestNow('2026-04-15 17:00:00');
    app(SlaService::class)->checkBreaches();

    expect(EscalationLog::where('ticket_id', $this->ticket->id)->count())->toBe(0)
        ->and($this->ticket->fresh()->resolution_breached)->toBeFalse();
});

it('el cierre automático cuenta desde la aprobación', function () {
    config(['tickets.auto_close_days' => 2]);

    Carbon::setTestNow('2026-04-10 10:00:00');
    $this->service->resolve($this->ticket, $this->agent);

    Carbon::setTestNow('2026-04-14 10:00:00');
    $this->service->approveResolution($this->ticket->fresh(), $this->supervisor);

    Carbon::setTestNow('2026-04-15 10:00:00');
    (new AutoCloseTicketsJob)->handle($this->service);
    expect($this->ticket->fresh()->status)->toBe(TicketStatus::Resuelto);

    Carbon::setTestNow('2026-04-16 11:00:00');
    (new AutoCloseTicketsJob)->handle($this->service);
    expect($this->ticket->fresh()->status)->toBe(TicketStatus::Cerrado);
});

it('el cierre automático no toca tickets Por aprobar', function () {
    config(['tickets.auto_close_days' => 2]);

    Carbon::setTestNow('2026-04-10 10:00:00');
    $this->service->resolve($this->ticket, $this->agent);

    Carbon::setTestNow('2026-04-20 10:00:00');
    (new AutoCloseTicketsJob)->handle($this->service);

    expect($this->ticket->fresh()->status)->toBe(TicketStatus::PorAprobar);
});

it('el portal muestra Por aprobar como En revisión', function () {
    expect(TicketStatus::PorAprobar->getRequesterLabel())->toBe('En revisión')
        ->and(TicketStatus::Resuelto->getRequesterLabel())->toBe('Resuelto');
});

it('los scopes devuelven los tickets que cada usuario puede aprobar', function () {
    $this->service->resolve($this->ticket, $this->agent);

    $otherTicket = Ticket::factory()->create(['status' => TicketStatus::PorAprobar]);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    expect(Ticket::awaitingApproval()->count())->toBe(2)
        ->and(Ticket::awaitingApprovalFor($this->supervisor)->pluck('id')->all())->toBe([$this->ticket->id])
        ->and(Ticket::awaitingApprovalFor($admin)->count())->toBe(2)
        ->and(Ticket::awaitingApprovalFor($this->agent)->count())->toBe(0)
        ->and(Ticket::open()->whereKey($otherTicket->id)->exists())->toBeTrue();
});

describe('acciones en el panel de soporte', function () {
    beforeEach(function () {
        Filament::setCurrentPanel(Filament::getPanel('soporte'));
    });

    it('el agente ve que la resolución quedará por aprobar', function () {
        $this->actingAs($this->agent);

        Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()])
            ->mountAction('resolve')
            ->assertMountedActionModalSee('quedará Por aprobar')
            ->callMountedAction();

        expect($this->ticket->fresh()->status)->toBe(TicketStatus::PorAprobar);
    });

    it('mientras está Por aprobar el agente no puede resolver ni aprobar', function () {
        $this->service->resolve($this->ticket, $this->agent);
        $this->actingAs($this->agent);

        Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()])
            ->assertActionHidden('resolve')
            ->assertActionHidden('approveResolution')
            ->assertActionHidden('rejectResolution')
            ->assertActionHidden('transfer')
            ->assertActionVisible('respond');
    });

    it('el coordinador del departamento aprueba desde la vista del ticket', function () {
        $this->service->resolve($this->ticket, $this->agent);
        $this->actingAs($this->supervisor);

        Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()])
            ->assertActionVisible('approveResolution')
            ->assertActionVisible('rejectResolution')
            ->callAction('approveResolution')
            ->assertHasNoActionErrors();

        expect($this->ticket->fresh()->status)->toBe(TicketStatus::Resuelto);
        Notification::assertSentTo($this->requester, TicketResolvedNotification::class);
    });

    it('el coordinador devuelve al agente con motivo obligatorio', function () {
        $this->service->resolve($this->ticket, $this->agent);
        $this->actingAs($this->supervisor);

        Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()])
            ->callAction('rejectResolution', ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        expect($this->ticket->fresh()->status)->toBe(TicketStatus::PorAprobar);

        Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()])
            ->callAction('rejectResolution', ['reason' => 'Falta evidencia de la solución.'])
            ->assertHasNoActionErrors();

        expect($this->ticket->fresh()->status)->toBe(TicketStatus::EnProgreso);
    });

    it('las acciones de aprobación no aparecen si el ticket no está Por aprobar', function () {
        $this->actingAs($this->supervisor);

        Livewire::test(ViewTicket::class, ['record' => $this->ticket->getRouteKey()])
            ->assertActionHidden('approveResolution')
            ->assertActionHidden('rejectResolution');
    });
});
