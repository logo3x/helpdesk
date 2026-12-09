<div>

    <style>
        @keyframes msgSlideIn {
            from { opacity: 0; transform: translateY(8px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes headerFade {
            from { opacity: 0; transform: translateY(-6px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .msg-anim { animation: msgSlideIn .3s ease both; }
        .header-anim { animation: headerFade .25s ease both; }
    </style>

    {{-- Header --}}
    <div class="mb-6 header-anim">
        <div class="mb-3">
            <flux:button :href="route('portal.tickets.index')" variant="ghost" icon="arrow-left" size="sm" wire:navigate>
                Volver a mis tickets
            </flux:button>
        </div>

        <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white p-5 shadow-sm dark:border-zinc-700/80 dark:bg-zinc-900/80">
            <div class="flex flex-wrap items-center gap-2 mb-3">
                <span class="inline-flex items-center rounded-md bg-zinc-100 px-2.5 py-1 text-sm font-mono font-bold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                    {{ $ticket->number }}
                </span>
                <flux:badge size="sm" :color="match($ticket->status->value) {
                    'nuevo' => 'sky',
                    'asignado' => 'blue',
                    'en_progreso' => 'amber',
                    'pendiente_cliente' => 'zinc',
                    'por_aprobar' => 'amber',
                    'resuelto' => 'green',
                    'cerrado' => 'zinc',
                    'reabierto' => 'red',
                    default => 'zinc',
                }">{{ $ticket->status->getRequesterLabel() }}</flux:badge>
                <flux:badge size="sm" :color="match($ticket->priority->value) {
                    'planificada' => 'zinc',
                    'baja' => 'sky',
                    'media' => 'amber',
                    'alta', 'critica' => 'red',
                    default => 'zinc',
                }">{{ $ticket->priority->getLabel() }}</flux:badge>
            </div>

            <flux:heading size="lg" class="leading-snug">{{ $ticket->subject }}</flux:heading>

            <div class="mt-2 flex flex-wrap gap-3 text-xs text-zinc-400">
                <span class="flex items-center gap-1">
                    <flux:icon name="clock" class="size-3" />
                    Creado {{ $ticket->created_at->diffForHumans() }}
                </span>
                @if ($ticket->category)
                    <span class="flex items-center gap-1">
                        <flux:icon name="tag" class="size-3" />
                        {{ $ticket->category->name }}
                    </span>
                @endif
                @if ($ticket->assignee)
                    <span class="flex items-center gap-1">
                        <flux:icon name="user" class="size-3" />
                        {{ $ticket->assignee->name }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    @php
        $description = \App\Services\TicketDescriptionParser::parse($ticket->description);
        $ticketAttachments = $ticket->getMedia('attachments');
        $messageCount = 1 + $comments->where('is_system_event', false)->count();
    @endphp

    {{-- Encabezado conversación --}}
    <div class="mb-4 flex items-center gap-2">
        <flux:icon name="chat-bubble-left-right" class="size-5 text-zinc-400" />
        <flux:heading size="sm" class="text-zinc-600 dark:text-zinc-400">Conversación</flux:heading>
        <span class="ml-auto rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-500 dark:bg-zinc-800">
            {{ $messageCount }} {{ $messageCount === 1 ? 'mensaje' : 'mensajes' }}
        </span>
    </div>

    {{-- Hilo: tus mensajes a la derecha, los de soporte a la izquierda --}}
    <div class="space-y-5">
        {{-- Mensaje original --}}
        <div class="msg-anim flex flex-row-reverse gap-3" style="animation-delay: 0ms">
            <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-sky-400 to-sky-600 text-xs font-bold text-white shadow-sm">
                {{ $ticket->requester?->initials() ?? '?' }}
            </div>
            <div class="flex min-w-0 max-w-[90%] flex-col items-end sm:max-w-[80%]">
                <div class="mb-1.5 flex flex-wrap items-center justify-end gap-1.5 text-xs text-zinc-500">
                    <span class="font-semibold text-zinc-800 dark:text-zinc-200">Tú</span>
                    <flux:badge size="sm" color="sky">Mensaje original</flux:badge>
                    <flux:badge size="sm" :color="$description['fromAssistant'] ? 'violet' : 'zinc'">
                        {{ $description['fromAssistant'] ? 'Desde el asistente virtual' : 'Creado en el portal' }}
                    </flux:badge>
                    <span class="text-zinc-300">·</span>
                    <span title="{{ $ticket->created_at->format('d/m/Y H:i') }}">{{ $ticket->created_at->diffForHumans() }}</span>
                </div>
                <div class="ticket-msg w-full rounded-2xl rounded-tr-sm border border-sky-100 bg-sky-50/80 px-4 py-3 text-sm text-zinc-800 shadow-sm dark:border-sky-900/50 dark:bg-sky-950/40 dark:text-zinc-100">
                    @if ($description['fromAssistant'])
                        @if ($description['summary'])
                            <div class="rounded-lg border-l-4 border-violet-400 bg-white/70 px-3 py-2 dark:bg-zinc-900/50">
                                <div class="text-[0.7rem] font-semibold uppercase tracking-wide text-zinc-500">Problema reportado</div>
                                <div class="font-semibold">{{ $description['summary'] }}</div>
                            </div>
                        @endif
                        @if ($description['transcript'])
                            <details class="mt-2">
                                <summary class="cursor-pointer text-xs font-medium text-sky-700 dark:text-sky-400">
                                    Ver conversación con el asistente ({{ $description['messages'] }} {{ $description['messages'] === 1 ? 'mensaje' : 'mensajes' }})
                                </summary>
                                <div class="mt-2">
                                    {!! \App\Services\MarkdownRenderer::safe($description['transcript']) !!}
                                </div>
                            </details>
                        @endif
                    @else
                        {!! \App\Services\MarkdownRenderer::safe($description['body']) !!}
                    @endif

                    @if ($ticketAttachments->isNotEmpty())
                        <div class="mt-3 border-t border-sky-100 pt-3 dark:border-sky-900/50">
                            <div class="mb-2 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-zinc-500">
                                <flux:icon name="paper-clip" class="size-3.5" />
                                Adjuntos ({{ $ticketAttachments->count() }})
                            </div>
                            <x-attachment-viewer :files="$ticketAttachments" />
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Comentarios --}}
        @forelse ($comments as $idx => $comment)
            @if ($comment->is_system_event)
                <div class="msg-anim flex items-center gap-3 py-1" style="animation-delay: {{ ($idx + 1) * 50 }}ms">
                    <span class="h-px flex-1 bg-zinc-200/60 dark:bg-zinc-700/60"></span>
                    <div class="flex items-center gap-1.5 rounded-full border border-zinc-200/80 bg-white px-3 py-1 text-xs text-zinc-500 shadow-sm dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">
                        <flux:icon name="arrow-path" class="size-3 text-zinc-400" />
                        <span class="ticket-msg-system">
                            {!! \App\Services\MarkdownRenderer::safe($comment->body) !!}
                        </span>
                        @if ($comment->user)
                            <span class="text-zinc-300 dark:text-zinc-600">·</span>
                            <span>{{ $comment->user->name }}</span>
                        @endif
                        <span class="text-zinc-300 dark:text-zinc-600">·</span>
                        <span title="{{ $comment->created_at->format('d/m/Y H:i') }}">{{ $comment->created_at->diffForHumans() }}</span>
                    </div>
                    <span class="h-px flex-1 bg-zinc-200/60 dark:bg-zinc-700/60"></span>
                </div>
            @else
                @php
                    $isRequester = $comment->user_id === $ticket->requester_id;
                    $commentAttachments = $comment->media->where('collection_name', 'attachments');
                @endphp

                <div @class(['msg-anim flex gap-3', 'flex-row-reverse' => $isRequester]) style="animation-delay: {{ ($idx + 1) * 50 }}ms">
                    <div @class([
                        'flex size-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br text-xs font-bold text-white shadow-sm',
                        'from-sky-400 to-sky-600' => $isRequester,
                        'from-emerald-500 to-emerald-700' => ! $isRequester,
                    ])>
                        {{ $comment->user?->initials() ?? '?' }}
                    </div>
                    <div @class(['flex min-w-0 max-w-[90%] flex-col sm:max-w-[80%]', 'items-end' => $isRequester, 'items-start' => ! $isRequester])>
                        <div @class(['mb-1.5 flex flex-wrap items-center gap-1.5 text-xs text-zinc-500', 'justify-end' => $isRequester])>
                            <span class="font-semibold text-zinc-800 dark:text-zinc-200">
                                {{ $isRequester ? 'Tú' : ($comment->user?->name ?? 'Soporte') }}
                            </span>
                            @unless ($isRequester)
                                <flux:badge size="sm" color="emerald">Soporte</flux:badge>
                            @endunless
                            <span class="text-zinc-300">·</span>
                            <span title="{{ $comment->created_at->format('d/m/Y H:i') }}">{{ $comment->created_at->diffForHumans() }}</span>
                        </div>
                        <div @class([
                            'ticket-msg w-full rounded-2xl border px-4 py-3 text-sm text-zinc-800 shadow-sm dark:text-zinc-100',
                            'rounded-tr-sm border-sky-100 bg-sky-50/80 dark:border-sky-900/50 dark:bg-sky-950/40' => $isRequester,
                            'rounded-tl-sm border-emerald-100 bg-emerald-50/80 dark:border-emerald-900/50 dark:bg-emerald-950/40' => ! $isRequester,
                        ])>
                            {!! \App\Services\MarkdownRenderer::safe($comment->body) !!}

                            @if ($commentAttachments->isNotEmpty())
                                <x-attachment-viewer :files="$commentAttachments" compact class="mt-3" />
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        @empty
            <div class="rounded-xl border border-dashed border-zinc-200 py-8 text-center dark:border-zinc-700">
                <flux:icon name="chat-bubble-left" class="mx-auto mb-2 size-8 text-zinc-300" />
                <flux:text size="sm" class="text-zinc-400">Sin respuestas aún. Cuando un agente comente verás su mensaje aquí.</flux:text>
            </div>
        @endforelse
    </div>

    {{-- Estilos markdown --}}
    <style>
        .ticket-msg-system > :first-child,
        .ticket-msg-system p { display: inline; margin: 0; }
        .ticket-msg-system strong { font-weight: 600; }
        .ticket-msg-system code {
            background: rgba(0,0,0,.06); padding: .05rem .3rem;
            border-radius: .2rem; font-size: .85em;
        }
        .dark .ticket-msg-system code { background: rgba(255,255,255,.08); }

        .ticket-msg > :first-child { margin-top: 0 !important; }
        .ticket-msg > :last-child { margin-bottom: 0 !important; }
        .ticket-msg p { margin: .4rem 0; line-height: 1.55; }
        .ticket-msg h1 { font-size: 1.15rem; font-weight: 600; margin: .75rem 0 .4rem; }
        .ticket-msg h2 { font-size: 1.05rem; font-weight: 600; margin: .75rem 0 .4rem; }
        .ticket-msg h3 { font-size: .95rem; font-weight: 600; margin: .5rem 0 .4rem; }
        .ticket-msg ul, .ticket-msg ol { margin: .5rem 0; padding-left: 1.4rem; }
        .ticket-msg ul { list-style: disc; }
        .ticket-msg ol { list-style: decimal; }
        .ticket-msg li { margin: .2rem 0; }
        .ticket-msg strong { font-weight: 600; }
        .ticket-msg em { font-style: italic; }
        .ticket-msg code {
            background: rgba(0,0,0,.08); padding: .1rem .35rem;
            border-radius: .25rem; font-size: .85em;
        }
        .dark .ticket-msg code { background: rgba(255,255,255,.12); }
        .ticket-msg pre {
            background: rgba(0,0,0,.06); padding: .6rem;
            border-radius: .4rem; overflow-x: auto; margin: .5rem 0;
        }
        .ticket-msg pre code { background: transparent; padding: 0; }
        .ticket-msg a { color: #0369a1; text-decoration: underline; }
        .dark .ticket-msg a { color: #38bdf8; }
        .ticket-msg blockquote {
            border-left: 3px solid rgba(0,0,0,.15);
            padding-left: .75rem; color: rgba(0,0,0,.6); margin: .5rem 0;
        }
        .dark .ticket-msg blockquote {
            border-color: rgba(255,255,255,.2); color: rgba(255,255,255,.7);
        }
    </style>

    {{-- Formulario de respuesta --}}
    @if ($ticket->status->isOpen())
        <div class="mt-8 overflow-hidden rounded-xl border border-zinc-200/80 bg-white shadow-sm dark:border-zinc-700/80 dark:bg-zinc-900/80"
             style="animation: msgSlideIn .35s ease .15s both">
            <div class="flex items-center gap-2 border-b border-zinc-100 bg-zinc-50/80 px-5 py-3 dark:border-zinc-800 dark:bg-zinc-800/50">
                <flux:icon name="pencil-square" class="size-4 text-zinc-400" />
                <span class="text-sm font-medium text-zinc-600 dark:text-zinc-300">Tu respuesta</span>
            </div>
            <div class="p-5">
                <form wire:submit="addComment">
                    <flux:textarea
                        wire:model="commentBody"
                        placeholder="Escribe aquí más información, una pregunta o una actualización..."
                        rows="3"
                        required
                    />
                    {{-- flex-wrap: en celular los dos botones no caben en una fila y "Enviar respuesta" se salía de la tarjeta. --}}
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                        {{-- Botón: marcar como resuelto --}}
                        <div x-data="{ open: false }">
                            <flux:button
                                type="button"
                                variant="ghost"
                                icon="check-circle"
                                size="sm"
                                class="text-emerald-600 hover:text-emerald-700 dark:text-emerald-400"
                                @click="open = true"
                            >
                                Marcar como resuelto
                            </flux:button>

                            {{-- Confirmación --}}
                            <div x-show="open" x-cloak @keydown.escape.window="open = false"
                                 class="fixed inset-0 z-50 flex items-center justify-center p-4">
                                <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" @click="open = false"></div>
                                <div class="relative w-full max-w-sm rounded-2xl bg-white p-6 shadow-2xl dark:bg-zinc-900">
                                    <div class="mb-4 flex items-center gap-3">
                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-100 dark:bg-emerald-900">
                                            <flux:icon name="check-circle" class="size-5 text-emerald-600 dark:text-emerald-400" />
                                        </div>
                                        <div>
                                            <h3 class="text-base font-semibold text-zinc-900 dark:text-zinc-100">¿Confirmar solución?</h3>
                                            <p class="text-xs text-zinc-500">Esto cerrará el ticket y recibirás una encuesta de satisfacción.</p>
                                        </div>
                                    </div>
                                    <div class="flex gap-3 justify-end">
                                        <flux:button type="button" variant="ghost" size="sm" @click="open = false">Cancelar</flux:button>
                                        <flux:button type="button" variant="primary" size="sm" icon="check"
                                                     wire:click="resolveByRequester" @click="open = false"
                                                     wire:loading.attr="disabled">
                                            Sí, está resuelto
                                        </flux:button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <flux:button type="submit" variant="primary" icon="paper-airplane" class="max-sm:w-full">
                            Enviar respuesta
                        </flux:button>
                    </div>
                </form>
            </div>
        </div>
    @else
        <div class="mt-8 rounded-xl border border-dashed border-zinc-300 py-6 text-center dark:border-zinc-600">
            <flux:icon name="lock-closed" class="mx-auto mb-2 size-6 text-zinc-400" />
            <flux:text size="sm">Este ticket está <strong>{{ $ticket->status->getRequesterLabel() }}</strong> — no se pueden agregar comentarios.</flux:text>
            @if ($ticket->status === \App\Enums\TicketStatus::Resuelto)
                @php($autoCloseDays = (int) config('tickets.auto_close_days'))
                <flux:text size="sm" class="mt-1">
                    Se cerrará automáticamente {{ $autoCloseDays === 1 ? '1 día' : "{$autoCloseDays} días" }} después de resuelto y te enviaremos una encuesta corta.
                    Si el problema continúa, crea un ticket nuevo e indica el número <strong>{{ $ticket->number }}</strong>.
                </flux:text>
            @endif
        </div>
    @endif
</div>
