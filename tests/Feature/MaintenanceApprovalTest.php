<?php

use App\Enums\MaintenanceFrequency;
use App\Enums\MaintenanceStatus;
use App\Filament\Soporte\Resources\ScheduledMaintenances\Pages\EditScheduledMaintenance;
use App\Models\Asset;
use App\Models\Department;
use App\Models\ScheduledMaintenance;
use App\Models\User;
use App\Notifications\MaintenanceCompletionReviewedNotification;
use App\Notifications\MaintenanceCompletionSubmittedNotification;
use App\Services\MaintenanceApprovalService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['super_admin', 'admin', 'supervisor_soporte', 'agente_soporte', 'tecnico_campo'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }

    Filament::setCurrentPanel(Filament::getPanel('soporte'));
    Storage::fake('local');
    Notification::fake();

    $this->department = Department::factory()->create(['can_access_inventory' => true]);
    $this->otherDepartment = Department::factory()->create(['can_access_inventory' => true]);

    $this->agent = User::factory()->create(['department_id' => $this->department->id]);
    $this->agent->assignRole('agente_soporte');

    $this->supervisor = User::factory()->create(['department_id' => $this->department->id]);
    $this->supervisor->assignRole('supervisor_soporte');

    $this->otherSupervisor = User::factory()->create(['department_id' => $this->otherDepartment->id]);
    $this->otherSupervisor->assignRole('supervisor_soporte');

    $this->asset = Asset::factory()->create(['type' => 'laptop', 'department_id' => $this->department->id]);

    $this->maintenance = ScheduledMaintenance::create([
        'asset_id' => $this->asset->id,
        'agent_id' => $this->agent->id,
        'created_by_id' => $this->supervisor->id,
        'scheduled_at' => now()->addDays(3)->startOfDay(),
        'status' => MaintenanceStatus::Pendiente->value,
        'frequency' => MaintenanceFrequency::Cuatrimestral->value,
    ]);
});

/** Deja el mantenimiento "por aprobar" como si el agente lo hubiera entregado. */
function submitMaintenanceForApproval(ScheduledMaintenance $maintenance, User $agent): ScheduledMaintenance
{
    app(MaintenanceApprovalService::class)->submit($maintenance, $agent);

    return $maintenance->refresh();
}

it('aplica la regla común de aprobación según el rol', function () {
    $technician = User::factory()->create(['department_id' => $this->department->id]);
    $technician->assignRole('tecnico_campo');

    $agentSupervisor = User::factory()->create(['department_id' => $this->department->id]);
    $agentSupervisor->assignRole(['agente_soporte', 'supervisor_soporte']);

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    expect($this->agent->requiresCompletionApproval())->toBeTrue()
        ->and($technician->requiresCompletionApproval())->toBeTrue()
        ->and($agentSupervisor->requiresCompletionApproval())->toBeFalse()
        ->and($this->supervisor->requiresCompletionApproval())->toBeFalse()
        ->and($this->supervisor->canApproveWorkOf($this->agent, $this->department->id))->toBeTrue()
        ->and($this->otherSupervisor->canApproveWorkOf($this->agent, $this->department->id))->toBeFalse()
        ->and($admin->canApproveWorkOf($this->agent, $this->department->id))->toBeTrue()
        ->and($this->agent->canApproveWorkOf($this->agent, $this->department->id))->toBeFalse();
});

it('el agente marca cumplido y queda por aprobar sin crear el siguiente ciclo', function () {
    Livewire::actingAs($this->agent)
        ->test(EditScheduledMaintenance::class, ['record' => $this->maintenance->id])
        ->fillForm([
            'status' => MaintenanceStatus::Cumplido->value,
            'observations' => 'Limpieza interna y actualización de drivers.',
            'evidence' => [UploadedFile::fake()->image('evidencia.jpg')],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $this->maintenance->fresh();

    expect($fresh->status)->toBe(MaintenanceStatus::PorAprobar)
        ->and($fresh->submitted_at)->not->toBeNull()
        ->and($fresh->submitted_by_id)->toBe($this->agent->id)
        ->and($fresh->completed_at)->toBeNull()
        ->and($fresh->getMedia('evidence'))->toHaveCount(1)
        ->and(ScheduledMaintenance::where('parent_id', $fresh->id)->exists())->toBeFalse();

    Notification::assertSentTo($this->supervisor, MaintenanceCompletionSubmittedNotification::class);
    Notification::assertNotSentTo($this->otherSupervisor, MaintenanceCompletionSubmittedNotification::class);
});

it('el supervisor del departamento aprueba: queda cumplido, crea el siguiente y notifica al agente', function () {
    $maintenance = submitMaintenanceForApproval($this->maintenance, $this->agent);
    $submittedAt = $maintenance->submitted_at;

    Livewire::actingAs($this->supervisor)
        ->test(EditScheduledMaintenance::class, ['record' => $maintenance->id])
        ->callAction('approveCompletion')
        ->assertHasNoActionErrors();

    $fresh = $maintenance->fresh();

    expect($fresh->status)->toBe(MaintenanceStatus::Cumplido)
        ->and($fresh->approved_by_id)->toBe($this->supervisor->id)
        ->and($fresh->approved_at)->not->toBeNull()
        ->and($fresh->completed_at->equalTo($submittedAt))->toBeTrue()
        ->and($fresh->progress_percent)->toBe(100);

    $child = ScheduledMaintenance::where('parent_id', $fresh->id)->first();
    expect($child)->not->toBeNull()
        ->and($child->status)->toBe(MaintenanceStatus::Pendiente)
        ->and($child->scheduled_at->toDateString())
        ->toBe($maintenance->scheduled_at->copy()->addDays(MaintenanceFrequency::Cuatrimestral->days())->toDateString());

    Notification::assertSentTo(
        $this->agent,
        MaintenanceCompletionReviewedNotification::class,
        fn (MaintenanceCompletionReviewedNotification $n) => $n->approved === true,
    );
});

it('un supervisor de otro departamento no puede aprobar', function () {
    $maintenance = submitMaintenanceForApproval($this->maintenance, $this->agent);
    $service = app(MaintenanceApprovalService::class);

    expect($service->canApprove($this->otherSupervisor, $maintenance))->toBeFalse()
        ->and(ScheduledMaintenance::awaitingApprovalFor($this->otherSupervisor)->pluck('id')->all())->not->toContain($maintenance->id)
        ->and(ScheduledMaintenance::awaitingApprovalFor($this->supervisor)->pluck('id')->all())->toContain($maintenance->id);

    expect(fn () => $service->approve($maintenance, $this->otherSupervisor))
        ->toThrow(AuthorizationException::class);

    expect($maintenance->fresh()->status)->toBe(MaintenanceStatus::PorAprobar);
});

it('devolver exige motivo y deja el mantenimiento pendiente con el motivo y notifica', function () {
    $maintenance = submitMaintenanceForApproval($this->maintenance, $this->agent);
    $service = app(MaintenanceApprovalService::class);

    expect(fn () => $service->reject($maintenance, $this->supervisor, ' no '))
        ->toThrow(ValidationException::class);

    Livewire::actingAs($this->supervisor)
        ->test(EditScheduledMaintenance::class, ['record' => $maintenance->id])
        ->callAction('rejectCompletion', data: ['reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);

    Livewire::actingAs($this->supervisor)
        ->test(EditScheduledMaintenance::class, ['record' => $maintenance->id])
        ->callAction('rejectCompletion', data: ['reason' => 'Falta la foto del equipo armado.'])
        ->assertHasNoActionErrors();

    $fresh = $maintenance->fresh();

    expect($fresh->status)->toBe(MaintenanceStatus::Pendiente)
        ->and($fresh->rejection_reason)->toBe('Falta la foto del equipo armado.')
        ->and($fresh->rejected_at)->not->toBeNull()
        ->and($fresh->rejection_count)->toBe(1)
        ->and($fresh->wasReturned())->toBeTrue()
        ->and(ScheduledMaintenance::where('parent_id', $fresh->id)->exists())->toBeFalse();

    Notification::assertSentTo(
        $this->agent,
        MaintenanceCompletionReviewedNotification::class,
        fn (MaintenanceCompletionReviewedNotification $n) => $n->approved === false && $n->reason === 'Falta la foto del equipo armado.',
    );

    Livewire::actingAs($this->agent)
        ->test(EditScheduledMaintenance::class, ['record' => $maintenance->id])
        ->assertSee('Falta la foto del equipo armado.');
});

it('el supervisor que marca cumplido lo cierra directo', function () {
    Livewire::actingAs($this->supervisor)
        ->test(EditScheduledMaintenance::class, ['record' => $this->maintenance->id])
        ->fillForm([
            'status' => MaintenanceStatus::Cumplido->value,
            'observations' => 'Hecho por el supervisor.',
            'evidence' => [UploadedFile::fake()->image('evidencia.jpg')],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $this->maintenance->fresh();

    expect($fresh->status)->toBe(MaintenanceStatus::Cumplido)
        ->and($fresh->submitted_at)->toBeNull()
        ->and(ScheduledMaintenance::where('parent_id', $fresh->id)->exists())->toBeTrue();

    Notification::assertNothingSentTo($this->otherSupervisor);
    Notification::assertNotSentTo($this->supervisor, MaintenanceCompletionSubmittedNotification::class);
});

it('por aprobar no cuenta como cumplido ni como vencido', function () {
    $maintenance = submitMaintenanceForApproval($this->maintenance, $this->agent);
    $maintenance->forceFill(['scheduled_at' => now()->subDays(5)])->save();

    expect($maintenance->fresh()->isOverdue())->toBeFalse()
        ->and(MaintenanceStatus::PorAprobar->isClosed())->toBeFalse()
        ->and(MaintenanceStatus::PorAprobar->label())->toBe('Por aprobar')
        ->and(MaintenanceStatus::PorAprobar->color())->toBe('warning');
});
