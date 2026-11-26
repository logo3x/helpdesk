<?php

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Filament\Soporte\Resources\Tasks\Pages\CreateTask;
use App\Filament\Soporte\Resources\Tasks\Pages\EditTask;
use App\Filament\Soporte\Resources\Tasks\Pages\ListTasks;
use App\Jobs\NotifyDueTasksJob;
use App\Models\Department;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Notifications\TaskDueNotification;
use App\Notifications\TaskReviewedNotification;
use App\Notifications\TaskSubmittedNotification;
use App\Services\TaskService;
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

    $this->department = Department::factory()->create();
    $this->otherDepartment = Department::factory()->create();

    $this->agent = User::factory()->create(['department_id' => $this->department->id]);
    $this->agent->assignRole('agente_soporte');

    $this->otherAgent = User::factory()->create(['department_id' => $this->department->id]);
    $this->otherAgent->assignRole('tecnico_campo');

    $this->foreignAgent = User::factory()->create(['department_id' => $this->otherDepartment->id]);
    $this->foreignAgent->assignRole('agente_soporte');

    $this->supervisor = User::factory()->create(['department_id' => $this->department->id]);
    $this->supervisor->assignRole('supervisor_soporte');

    $this->otherSupervisor = User::factory()->create(['department_id' => $this->otherDepartment->id]);
    $this->otherSupervisor->assignRole('supervisor_soporte');
});

/**
 * @param  array<string, mixed>  $attributes
 */
function taskForAgent(User $agent, User $creator, array $attributes = []): Task
{
    return Task::factory()->create([
        'assigned_to_id' => $agent->id,
        'created_by_id' => $creator->id,
        'department_id' => $agent->department_id,
        ...$attributes,
    ]);
}

it('crear una tarea desde el panel notifica al asignado', function () {
    Livewire::actingAs($this->supervisor)
        ->test(CreateTask::class)
        ->fillForm([
            'title' => 'Inventariar switches del piso 3',
            'description' => 'Registrar **serial** y ubicación.',
            'assigned_to_id' => $this->agent->id,
            'priority' => TicketPriority::Alta->value,
            'due_at' => now()->addDays(2)->format('Y-m-d H:i'),
            'requires_evidence' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $task = Task::firstOrFail();

    expect($task->status)->toBe(TaskStatus::Pendiente)
        ->and($task->created_by_id)->toBe($this->supervisor->id)
        ->and($task->department_id)->toBe($this->department->id)
        ->and($task->priority)->toBe(TicketPriority::Alta)
        ->and($task->requires_evidence)->toBeTrue();

    Notification::assertSentTo($this->agent, TaskAssignedNotification::class);
});

it('un supervisor no puede asignar tareas fuera de su departamento', function () {
    Livewire::actingAs($this->supervisor)
        ->test(CreateTask::class)
        ->fillForm([
            'title' => 'Tarea ajena',
            'assigned_to_id' => $this->foreignAgent->id,
            'priority' => TicketPriority::Media->value,
            'due_at' => now()->addDays(2)->format('Y-m-d H:i'),
        ])
        ->call('create')
        ->assertHasFormErrors(['assigned_to_id']);

    expect(Task::count())->toBe(0);

    expect(fn () => app(TaskService::class)->create([
        'title' => 'Tarea ajena',
        'assigned_to_id' => $this->foreignAgent->id,
        'priority' => TicketPriority::Media,
        'due_at' => now()->addDay(),
    ], $this->supervisor))->toThrow(AuthorizationException::class);

    Notification::assertNotSentTo($this->foreignAgent, TaskAssignedNotification::class);
});

it('entregar sin evidencia falla cuando la tarea la exige', function () {
    $task = taskForAgent($this->agent, $this->supervisor, ['requires_evidence' => true]);

    expect(fn () => app(TaskService::class)->submit($task, $this->agent, 'Listo'))
        ->toThrow(ValidationException::class);

    expect($task->fresh()->status)->toBe(TaskStatus::Pendiente);

    $task->addMedia(UploadedFile::fake()->image('acta.jpg'))->toMediaCollection('evidence');
    app(TaskService::class)->submit($task->fresh(), $this->agent, 'Listo');

    expect($task->fresh()->status)->toBe(TaskStatus::PorAprobar);
});

it('la entrega del agente queda por aprobar y notifica a los aprobadores', function () {
    $task = taskForAgent($this->agent, $this->supervisor, ['status' => TaskStatus::EnProgreso]);

    Livewire::actingAs($this->agent)
        ->test(EditTask::class, ['record' => $task->id])
        ->callAction('submitTask', data: ['notes' => 'Se revisaron los 12 equipos.'])
        ->assertHasNoActionErrors();

    $fresh = $task->fresh();

    expect($fresh->status)->toBe(TaskStatus::PorAprobar)
        ->and($fresh->submitted_at)->not->toBeNull()
        ->and($fresh->completion_notes)->toBe('Se revisaron los 12 equipos.')
        ->and($fresh->progress_percent)->toBe(100)
        ->and(Task::awaitingApprovalFor($this->supervisor)->pluck('id')->all())->toContain($task->id)
        ->and(Task::awaitingApprovalFor($this->otherSupervisor)->pluck('id')->all())->not->toContain($task->id);

    Notification::assertSentTo($this->supervisor, TaskSubmittedNotification::class);
    Notification::assertNotSentTo($this->otherSupervisor, TaskSubmittedNotification::class);
});

it('la entrega de un supervisor queda completada directamente', function () {
    $supervisorTask = taskForAgent($this->supervisor, $this->supervisor);

    app(TaskService::class)->submit($supervisorTask, $this->supervisor);

    expect($supervisorTask->fresh()->status)->toBe(TaskStatus::Completada)
        ->and($supervisorTask->fresh()->completed_at)->not->toBeNull();

    Notification::assertNothingSent();
});

it('el supervisor del departamento aprueba y el asignado recibe la notificación', function () {
    $task = taskForAgent($this->agent, $this->supervisor);
    app(TaskService::class)->submit($task, $this->agent);

    expect(fn () => app(TaskService::class)->approve($task->fresh(), $this->otherSupervisor))
        ->toThrow(AuthorizationException::class);

    Livewire::actingAs($this->supervisor)
        ->test(EditTask::class, ['record' => $task->id])
        ->callAction('approveTask')
        ->assertHasNoActionErrors();

    $fresh = $task->fresh();

    expect($fresh->status)->toBe(TaskStatus::Completada)
        ->and($fresh->approved_by_id)->toBe($this->supervisor->id)
        ->and($fresh->completed_at)->not->toBeNull();

    Notification::assertSentTo(
        $this->agent,
        TaskReviewedNotification::class,
        fn (TaskReviewedNotification $n) => $n->approved === true,
    );
});

it('devolver exige motivo, vuelve a en progreso y notifica con el motivo', function () {
    $task = taskForAgent($this->agent, $this->supervisor);
    app(TaskService::class)->submit($task, $this->agent);

    expect(fn () => app(TaskService::class)->reject($task->fresh(), $this->supervisor, 'no'))
        ->toThrow(ValidationException::class);

    Livewire::actingAs($this->supervisor)
        ->test(EditTask::class, ['record' => $task->id])
        ->callAction('rejectTask', data: ['reason' => 'Faltan las fotos del rack.'])
        ->assertHasNoActionErrors();

    $fresh = $task->fresh();

    expect($fresh->status)->toBe(TaskStatus::EnProgreso)
        ->and($fresh->rejection_reason)->toBe('Faltan las fotos del rack.')
        ->and($fresh->rejection_count)->toBe(1)
        ->and($fresh->wasReturned())->toBeTrue();

    Notification::assertSentTo(
        $this->agent,
        TaskReviewedNotification::class,
        fn (TaskReviewedNotification $n) => $n->approved === false && $n->reason === 'Faltan las fotos del rack.',
    );

    Livewire::actingAs($this->agent)
        ->test(EditTask::class, ['record' => $task->id])
        ->assertSee('Faltan las fotos del rack.');
});

it('el aviso de vencimiento se envía una sola vez por caso', function () {
    $dueSoon = taskForAgent($this->agent, $this->supervisor, ['due_at' => now()->addHours(10)]);
    $overdue = taskForAgent($this->agent, $this->supervisor, ['due_at' => now()->subHours(3), 'status' => TaskStatus::EnProgreso]);
    $later = taskForAgent($this->agent, $this->supervisor, ['due_at' => now()->addDays(5)]);
    $done = taskForAgent($this->agent, $this->supervisor, ['due_at' => now()->subDay(), 'status' => TaskStatus::Completada]);

    (new NotifyDueTasksJob)->handle();
    (new NotifyDueTasksJob)->handle();

    Notification::assertSentToTimes($this->agent, TaskDueNotification::class, 2);
    Notification::assertSentTo($this->agent, TaskDueNotification::class, fn (TaskDueNotification $n) => $n->task->is($dueSoon) && ! $n->overdue);
    Notification::assertSentTo($this->agent, TaskDueNotification::class, fn (TaskDueNotification $n) => $n->task->is($overdue) && $n->overdue);

    expect($dueSoon->fresh()->notified_due_at)->not->toBeNull()
        ->and($overdue->fresh()->notified_overdue_at)->not->toBeNull()
        ->and($later->fresh()->notified_due_at)->toBeNull()
        ->and($done->fresh()->notified_overdue_at)->toBeNull();
});

it('el agente solo ve sus tareas en el listado del panel', function () {
    $mine = taskForAgent($this->agent, $this->supervisor);
    $others = taskForAgent($this->otherAgent, $this->supervisor);

    Livewire::actingAs($this->agent)
        ->test(ListTasks::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$others]);

    Livewire::actingAs($this->supervisor)
        ->test(ListTasks::class)
        ->assertCanSeeTableRecords([$mine, $others]);

    expect($this->agent->can('update', $others))->toBeFalse()
        ->and($this->agent->can('create', Task::class))->toBeFalse();
});

it('scopes útiles para las vistas de pendientes', function () {
    $open = taskForAgent($this->agent, $this->supervisor, ['due_at' => now()->addHours(30)]);
    $overdue = taskForAgent($this->agent, $this->supervisor, ['due_at' => now()->subHour()]);
    $closed = taskForAgent($this->agent, $this->supervisor, ['status' => TaskStatus::Cancelada]);

    expect(Task::open()->forAssignee($this->agent)->pluck('id')->all())->toEqualCanonicalizing([$open->id, $overdue->id])
        ->and(Task::overdue()->pluck('id')->all())->toBe([$overdue->id])
        ->and(Task::dueSoon()->pluck('id')->all())->toBe([$open->id])
        ->and(Task::dueSoon(24)->pluck('id')->all())->toBe([])
        ->and($overdue->isOverdue())->toBeTrue()
        ->and($closed->isOverdue())->toBeFalse();
});

it('solo el creador o un aprobador pueden cancelar', function () {
    $task = taskForAgent($this->agent, $this->supervisor);
    $service = app(TaskService::class);

    expect($service->canCancel($this->agent, $task))->toBeFalse()
        ->and($service->canCancel($this->otherSupervisor, $task))->toBeFalse();

    $service->cancel($task, $this->supervisor);

    expect($task->fresh()->status)->toBe(TaskStatus::Cancelada);
});
