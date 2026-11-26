<?php

namespace App\Filament\Soporte\Resources\Tickets\Concerns;

use App\Enums\TicketImpact;
use App\Enums\TicketStatus;
use App\Enums\TicketUrgency;
use App\Models\CannedResponse;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketCommentedNotification;
use App\Services\TicketService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Botones de trabajo del ticket (Responder, Tomar, Asignar, Recalibrar,
 * Resolver, Cerrar, Trasladar, Reabrir…) compartidos por la página Ver
 * y la página Editar, para tener las mismas herramientas en ambas.
 */
trait HasTicketWorkflowActions
{
    /**
     * @return array<int, Action>
     */
    protected function ticketWorkflowActions(): array
    {
        /** @var Ticket $ticket */
        $ticket = $this->getRecord();

        return [
            // ── Responder (acción principal de la vista) ───────────────
            // Mensaje al solicitante o nota interna, con respuestas
            // predefinidas. "Esperar respuesta del cliente" pausa el SLA
            // y activa los recordatorios / cierre automático
            // (AwaitingCustomerFollowUpJob).
            Action::make('respond')
                ->label('Responder')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('primary')
                ->visible(fn () => $ticket->status->isOpen() && (auth()->user()?->can('update', $ticket) ?? false))
                ->modalHeading('Responder el ticket '.$ticket->number)
                ->modalSubmitActionLabel('Enviar')
                ->modalWidth('2xl')
                ->schema([
                    Select::make('canned_response_id')
                        ->label('Respuesta predefinida')
                        ->helperText('Opcional. Inserta una plantilla y luego edítala si quieres.')
                        ->options(fn (): array => self::cannedResponseOptions())
                        ->searchable()
                        ->live()
                        ->dehydrated(false)
                        ->placeholder('— Sin respuesta predefinida —')
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if ($state && ($canned = CannedResponse::find($state))) {
                                $set('body', $canned->body);
                            }
                        }),

                    Textarea::make('body')
                        ->label('Mensaje')
                        ->rows(6)
                        ->required()
                        ->minLength(2)
                        ->maxLength(5000),

                    Toggle::make('is_private')
                        ->label('Nota interna (el solicitante no la ve)')
                        ->live(),

                    Toggle::make('await_customer')
                        ->label('Esperar respuesta del cliente')
                        ->helperText('Pausa el SLA. Si el cliente no responde, recibe recordatorios y el ticket se cierra solo a las '
                            .config('tickets.awaiting_customer.close_hours').' horas hábiles (1 jornada).')
                        ->visible(fn ($get) => ! $get('is_private') && $ticket->status !== TicketStatus::PorAprobar),
                ])
                ->action(function (array $data) use ($ticket): void {
                    $user = auth()->user();
                    abort_unless($user?->can('update', $ticket), 403);

                    $service = app(TicketService::class);
                    $isPrivate = (bool) ($data['is_private'] ?? false);

                    $comment = TicketComment::create([
                        'ticket_id' => $ticket->id,
                        'user_id' => $user->id,
                        'body' => $data['body'],
                        'is_private' => $isPrivate,
                    ]);

                    if (! $isPrivate) {
                        if ($ticket->first_responded_at === null) {
                            $service->markFirstResponse($ticket->fresh(), firstResponder: $user);
                        }

                        $fresh = $ticket->fresh();
                        $fresh->requester?->notify(new TicketCommentedNotification($fresh, $comment));

                        if (($data['await_customer'] ?? false) && ! in_array($fresh->status, [TicketStatus::PendienteCliente, TicketStatus::PorAprobar], true)) {
                            $service->pauseSla($fresh);
                        }
                    }

                    Notification::make()
                        ->title($isPrivate ? 'Nota interna guardada' : 'Respuesta enviada al solicitante')
                        ->success()
                        ->send();

                    $this->refreshFormData(['status', 'first_responded_at', 'paused_at']);
                }),

            // ── Tomar este ticket (solo agentes/técnicos) ──────────────
            // Self-assign con saludo personalizable: el agente puede
            // elegir una respuesta predefinida del depto/categoría o
            // editar el texto antes de enviarlo. Reemplaza el comentario
            // genérico anterior porque obligaba a todos a saludar igual.
            Action::make('claim')
                ->label('Tomar este ticket')
                ->icon('heroicon-o-hand-raised')
                ->color('primary')
                ->tooltip('Te asigna el ticket y publica un saludo automático al solicitante, que cuenta como primera respuesta del SLA. Úsalo cuando vayas a empezar a trabajar el caso ahora.')
                ->visible(fn () => $ticket->status->isOpen()
                    && $ticket->status !== TicketStatus::PorAprobar
                    && auth()->user()?->hasAnyRole(['agente_soporte', 'tecnico_campo'])
                    && $ticket->assigned_to_id !== auth()->id())
                ->modalHeading('Tomar este ticket')
                ->modalDescription('Te asignaremos el ticket y publicaremos un saludo al solicitante para que sepa que alguien lo va a atender. Puedes editar el texto o elegir una respuesta predefinida.')
                ->modalSubmitActionLabel('Tomar y comentar')
                ->fillForm(fn () => [
                    'body' => 'Hola, he tomado tu ticket y lo voy a revisar. Te contacto en breve con novedades.',
                ])
                ->schema([
                    Select::make('canned_response_id')
                        ->label('Respuesta predefinida')
                        ->helperText('Opcional. Inserta una plantilla y luego edítala si quieres.')
                        ->options(function () {
                            $user = auth()->user();
                            $query = CannedResponse::query()->where('is_active', true);

                            // Mismo scope que CommentsRelationManager:
                            // por categoría del ticket → del depto del
                            // usuario → globales (sin categoría).
                            if ($user && ! $user->hasAnyRole(['super_admin', 'admin']) && $user->department_id) {
                                $query->where(function ($q) use ($user) {
                                    $q->whereHas('category', fn ($sub) => $sub->where('department_id', $user->department_id))
                                        ->orWhereNull('category_id');
                                });
                            }

                            return $query->orderBy('sort_order')->pluck('title', 'id')->all();
                        })
                        ->searchable()
                        ->live()
                        ->dehydrated(false)
                        ->placeholder('— Sin respuesta predefinida —')
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if (! $state) {
                                return;
                            }

                            $canned = CannedResponse::find($state);
                            if ($canned) {
                                $set('body', $canned->body);
                            }
                        }),

                    Textarea::make('body')
                        ->label('Comentario al solicitante')
                        ->rows(4)
                        ->required()
                        ->minLength(5)
                        ->maxLength(5000),
                ])
                ->action(function (array $data) use ($ticket): void {
                    $user = auth()->user();
                    abort_unless($user?->can('update', $ticket), 403);

                    $service = app(TicketService::class);

                    // Asignamos sin auto-comment (autoComment=false)
                    // porque a continuación creamos el comentario con
                    // el texto que el agente eligió/editó. Evita el
                    // saludo genérico cuando hay uno custom.
                    $service->assign($ticket, $user, autoComment: false);

                    $comment = TicketComment::create([
                        'ticket_id' => $ticket->id,
                        'user_id' => $user->id,
                        'body' => $data['body'],
                        'is_private' => false,
                    ]);

                    // Marca first_responded_at + transición a EnProgreso.
                    $service->markFirstResponse($ticket->fresh(), firstResponder: $user);

                    // Notificamos al solicitante igual que cuando se
                    // crea un comentario público desde la tabla.
                    $fresh = $ticket->fresh();
                    if ($fresh->requester) {
                        $fresh->requester->notify(new TicketCommentedNotification($fresh, $comment));
                    }

                    Notification::make()
                        ->title('Ticket tomado')
                        ->body('Quedaste como asignado y se notificó al solicitante con tu comentario.')
                        ->success()
                        ->send();

                    $this->refreshFormData(['status', 'assigned_to_id', 'first_responded_at']);
                }),

            // ── Asignar a otro agente (solo supervisor / admin) ────────
            // Mantiene el dropdown para elegir a quién del equipo asignar.
            Action::make('assign')
                ->label('Asignar')
                ->icon('heroicon-o-user-plus')
                ->color('primary')
                ->visible(fn () => $ticket->status->isOpen()
                    && $ticket->status !== TicketStatus::PorAprobar
                    && auth()->user()?->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte']))
                ->schema([
                    Select::make('assigned_to_id')
                        ->label('Asignar a')
                        ->helperText('Solo agentes del departamento del ticket. Si el ticket está mal clasificado, usa "Trasladar a otro depto.".')
                        ->options(function () use ($ticket) {
                            $currentUser = auth()->user();

                            // Super_admin y admin ven agentes de todos
                            // los departamentos (no tienen scope).
                            $query = User::query()
                                ->whereHas('roles', fn ($q) => $q->whereIn('name', [
                                    'agente_soporte', 'tecnico_campo',
                                ]));

                            // Supervisor: solo agentes del mismo depto
                            // del ticket (que coincide con el suyo por
                            // el scope de getEloquentQuery del Resource).
                            if ($currentUser && ! $currentUser->hasAnyRole(['super_admin', 'admin'])) {
                                $query->where('department_id', $ticket->department_id);
                            }

                            return $query->orderBy('name')->pluck('name', 'id')->all();
                        })
                        ->searchable()
                        ->required(),
                ])
                ->action(function (array $data) use ($ticket): void {
                    abort_unless(auth()->user()?->can('update', $ticket), 403);
                    app(TicketService::class)->assign($ticket, User::findOrFail($data['assigned_to_id']));
                    Notification::make()->title('Ticket asignado')->success()->send();
                    $this->refreshFormData(['status', 'assigned_to_id']);
                }),

            // ── Recalibrar prioridad (supervisor / admin) ──────────────
            // Permite corregir la clasificación inicial (impacto × urgencia)
            // cuando el solicitante minimizó/exageró la criticidad. Recalcula
            // la prioridad y el SLA preservando el origen del reloj (created_at)
            // y deja traza en el activity log con el motivo del cambio.
            Action::make('recalibratePriority')
                ->label('Recalibrar prioridad')
                ->icon('heroicon-o-scale')
                ->color('warning')
                ->visible(fn () => auth()->user()?->hasAnyRole(['super_admin', 'admin', 'supervisor_soporte'])
                    && $ticket->status->isOpen())
                ->fillForm(fn () => [
                    'impact' => $ticket->impact?->value,
                    'urgency' => $ticket->urgency?->value,
                ])
                ->schema([
                    Select::make('impact')
                        ->label('Impacto')
                        ->options(TicketImpact::class)
                        ->required()
                        ->helperText('Alcance real: Bajo (solicitante), Medio (equipo), Alto (toda la empresa).'),
                    Select::make('urgency')
                        ->label('Urgencia')
                        ->options(TicketUrgency::class)
                        ->required()
                        ->helperText('Qué tan rápido se necesita solución.'),
                    Textarea::make('reason')
                        ->label('Motivo del ajuste')
                        ->rows(2)
                        ->required()
                        ->maxLength(500)
                        ->placeholder('Ej: "El solicitante subestimó el impacto: afecta a toda el área de contabilidad, no solo a él."'),
                ])
                ->action(function (array $data) use ($ticket): void {
                    abort_unless(auth()->user()?->can('update', $ticket), 403);
                    // El service ya normaliza TicketImpact|string y
                    // TicketUrgency|string, así que pasamos el valor
                    // tal cual viene del form (puede ser enum o string).
                    app(TicketService::class)->recalibratePriority(
                        $ticket,
                        $data['impact'],
                        $data['urgency'],
                        $data['reason'] ?? null,
                    );
                    Notification::make()
                        ->title('Prioridad recalibrada')
                        ->body('Se recalculó el SLA y quedó registrado en el historial.')
                        ->success()
                        ->send();
                    $this->refreshFormData(['impact', 'urgency', 'priority', 'first_response_due_at', 'resolution_due_at']);
                }),

            // "Registrar respuesta externa" — para casos donde el agente
            // ya respondió al usuario por Teams/llamada/correo externo y
            // necesita parar el reloj de SLA de primera respuesta sin
            // escribir un comentario en el ticket. NO es lo mismo que
            // "Tomar este ticket" (esa además auto-asigna y publica saludo).
            Action::make('markFirstResponse')
                ->label('Registrar respuesta externa')
                ->icon('heroicon-o-phone')
                ->color('info')
                ->tooltip('Solo si ya respondiste al solicitante por Teams, llamada o correo. Detiene el reloj de SLA de primera respuesta sin publicar un comentario en el ticket. Si vas a responder aquí mismo, usa "Responder" o "Tomar este ticket".')
                ->visible(fn () => $ticket->first_responded_at === null && $ticket->status->isOpen())
                ->requiresConfirmation()
                ->modalHeading('Registrar respuesta externa')
                ->modalDescription('Usa esta opción solo si ya respondiste al solicitante por un canal externo (Teams, llamada, correo). Esto NO envía nada al cliente — solo detiene el reloj de SLA de primera respuesta.')
                ->modalSubmitActionLabel('Sí, ya respondí externamente')
                ->action(function () use ($ticket): void {
                    abort_unless(auth()->user()?->can('update', $ticket), 403);
                    app(TicketService::class)->markFirstResponse($ticket);
                    Notification::make()->title('Respuesta externa registrada')->success()->send();
                    $this->refreshFormData(['status', 'first_responded_at']);
                }),

            Action::make('resolve')
                ->label('Resolver')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn () => in_array($ticket->status, [
                    TicketStatus::EnProgreso,
                    TicketStatus::Asignado,
                    TicketStatus::Reabierto,
                    TicketStatus::PendienteCliente,
                ], true))
                ->requiresConfirmation()
                ->modalDescription(function (): string {
                    $days = (int) config('tickets.auto_close_days');
                    $daysLabel = $days === 1 ? '1 día' : "{$days} días";
                    $user = auth()->user();

                    if ($user instanceof User && app(TicketService::class)->requiresResolutionApproval($user)) {
                        return 'El ticket quedará Por aprobar hasta que tu coordinador revise la resolución. El SLA se detiene ahora y el solicitante recibe el aviso cuando el coordinador la apruebe. '
                            ."Si no hay novedades, el ticket se cierra solo {$daysLabel} después de la aprobación y se le envía la encuesta de satisfacción.";
                    }

                    return "Se detiene el SLA de resolución y se avisa al solicitante. Si no hay novedades, el ticket se cierra solo {$daysLabel} después y se le envía la encuesta de satisfacción.";
                })
                ->action(function () use ($ticket): void {
                    $user = auth()->user();
                    abort_unless($user?->can('update', $ticket), 403);

                    $resolved = app(TicketService::class)->resolve($ticket, $user);

                    if ($resolved->status === TicketStatus::PorAprobar) {
                        Notification::make()
                            ->title('Resolución enviada a aprobación')
                            ->body('Tu coordinador la revisará antes de avisar al solicitante.')
                            ->success()
                            ->send();
                    } else {
                        Notification::make()->title('Ticket resuelto')->success()->send();
                    }

                    $this->refreshFormData(['status', 'resolved_at']);
                }),

            // ── Aprobación de la resolución (coordinador / admin) ──────
            // Solo visibles mientras el ticket está "Por aprobar" y para
            // quien puede aprobar (supervisor del depto o administrador).
            Action::make('approveResolution')
                ->label('Aprobar resolución')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn () => self::canApproveResolution($ticket))
                ->requiresConfirmation()
                ->modalHeading('Aprobar la resolución')
                ->modalDescription(fn () => 'El ticket pasa a Resuelto y se avisa al solicitante. El SLA se mide hasta que '
                    .($ticket->resolutionSubmittedBy?->name ?? 'el agente').' entregó la resolución.')
                ->modalSubmitActionLabel('Sí, aprobar')
                ->action(function () use ($ticket): void {
                    abort_unless(self::canApproveResolution($ticket), 403);

                    app(TicketService::class)->approveResolution($ticket, auth()->user());

                    Notification::make()->title('Resolución aprobada')->body('Se avisó al solicitante y al agente.')->success()->send();
                    $this->refreshFormData(['status', 'resolved_at']);
                }),

            Action::make('rejectResolution')
                ->label('Devolver al agente')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->visible(fn () => self::canApproveResolution($ticket))
                ->modalHeading('Devolver la resolución al agente')
                ->modalDescription('El ticket vuelve a En progreso y el agente recibe el motivo. El tiempo de espera de tu revisión no cuenta contra el SLA.')
                ->modalSubmitActionLabel('Devolver')
                ->schema([
                    Textarea::make('reason')
                        ->label('Motivo')
                        ->rows(3)
                        ->required()
                        ->minLength(5)
                        ->maxLength(1000)
                        ->placeholder('Ej: "Falta confirmar con el usuario que ya puede ingresar a SAP."'),
                ])
                ->action(function (array $data) use ($ticket): void {
                    abort_unless(self::canApproveResolution($ticket), 403);

                    app(TicketService::class)->rejectResolution($ticket, auth()->user(), $data['reason']);

                    Notification::make()->title('Resolución devuelta al agente')->warning()->send();
                    $this->refreshFormData(['status', 'paused_minutes']);
                }),

            Action::make('close')
                ->label('Cerrar')
                ->icon('heroicon-o-lock-closed')
                ->color('gray')
                ->visible(fn () => $ticket->status === TicketStatus::Resuelto)
                ->requiresConfirmation()
                ->action(function () use ($ticket): void {
                    abort_unless(auth()->user()?->can('update', $ticket), 403);
                    app(TicketService::class)->close($ticket);
                    Notification::make()->title('Ticket cerrado')->success()->send();
                    $this->refreshFormData(['status', 'closed_at']);
                }),

            Action::make('transfer')
                ->label('Trasladar a otro depto.')
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                // Usamos el Policy directamente para tener una sola fuente
                // de verdad. La comprobación hasAnyRole anterior podía
                // desincronizarse si alguien cambiaba el policy.
                ->visible(fn () => auth()->user()?->can('transfer', $ticket)
                    && $ticket->status->isOpen()
                    && $ticket->status !== TicketStatus::PorAprobar)
                ->schema([
                    Select::make('department_id')
                        ->label('Nuevo departamento')
                        ->options(fn () => Department::where('is_active', true)
                            ->where('id', '!=', $ticket->department_id)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->required()
                        ->searchable(),
                    Textarea::make('reason')
                        ->label('Motivo del traslado')
                        ->rows(2)
                        ->placeholder('Se notificará al solicitante este motivo.')
                        ->maxLength(500),
                ])
                ->action(function (array $data) use ($ticket): void {
                    abort_unless(auth()->user()?->can('transfer', $ticket), 403);

                    app(TicketService::class)->transfer(
                        ticket: $ticket,
                        toDepartment: Department::findOrFail($data['department_id']),
                        reason: $data['reason'] ?? null,
                    );

                    Notification::make()
                        ->title("Ticket trasladado a {$ticket->fresh()->department?->name}")
                        ->body('Se notificó al solicitante, a los supervisores destino y queda registrado en el historial del ticket.')
                        ->success()
                        ->send();

                    $this->refreshFormData(['department_id', 'assigned_to_id', 'category_id']);
                }),

            Action::make('reopen')
                ->label('Reabrir')
                ->icon('heroicon-o-arrow-path')
                ->color('danger')
                ->visible(fn () => in_array($ticket->status, [TicketStatus::Resuelto, TicketStatus::Cerrado], true))
                ->requiresConfirmation()
                ->action(function () use ($ticket): void {
                    abort_unless(auth()->user()?->can('update', $ticket), 403);
                    app(TicketService::class)->reopen($ticket);
                    Notification::make()->title('Ticket reabierto')->warning()->send();
                    $this->refreshFormData(['status', 'reopened_at', 'resolved_at', 'closed_at']);
                }),
        ];
    }

    /**
     * ¿El usuario autenticado puede aprobar o devolver la resolución?
     */
    protected static function canApproveResolution(Ticket $ticket): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TicketService::class)->canApproveResolution($user, $ticket);
    }

    /**
     * Respuestas predefinidas activas: por categoría del depto del
     * usuario o globales (admin ve todas).
     *
     * @return array<int, string>
     */
    protected static function cannedResponseOptions(): array
    {
        $user = auth()->user();
        $query = CannedResponse::query()->where('is_active', true);

        if ($user && ! $user->hasAnyRole(['super_admin', 'admin']) && $user->department_id) {
            $query->where(fn ($q) => $q
                ->whereHas('category', fn ($sub) => $sub->where('department_id', $user->department_id))
                ->orWhereNull('category_id'));
        }

        return $query->orderBy('sort_order')->pluck('title', 'id')->all();
    }
}
