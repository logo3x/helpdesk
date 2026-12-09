<x-filament-panels::page>
    @php
        $columns = [
            ['key' => 'open', 'label' => 'Abiertos', 'help' => $help['open']],
            ['key' => 'overdue', 'label' => 'Vencidos', 'help' => $help['overdue']],
            ['key' => 'due_soon', 'label' => 'Vencen en 48 h', 'help' => $help['due_soon']],
            ['key' => 'awaiting', 'label' => 'Por aprobar', 'help' => $help['awaiting']],
            ['key' => 'returned', 'label' => 'Devueltos', 'help' => $help['returned']],
            ['key' => 'completed', 'label' => 'Completados 30 d', 'help' => $help['completed']],
            ['key' => 'on_time_percent', 'label' => '% a tiempo', 'help' => $help['on_time']],
        ];
        $sortArrow = fn (string $column): string => $sortState['column'] === $column
            ? ($sortState['direction'] === 'desc' ? '▼' : '▲')
            : '↕';
    @endphp

    <div class="flex flex-col gap-6">
        @if ($isAdmin)
            <div class="flex flex-wrap items-center gap-3">
                <label for="team-department" class="text-sm font-medium text-gray-700 dark:text-gray-300">Departamento</label>
                <x-filament::input.wrapper class="w-full sm:w-72">
                    <x-filament::input.select id="team-department" wire:model.live="department">
                        <option value="">Todos los departamentos</option>
                        @foreach ($departments as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        @endif

        {{-- Bandeja "Por aprobar" --}}
        <section class="flex flex-col gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <header class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                        <x-filament::icon icon="heroicon-o-hand-raised" class="size-5" />
                    </span>
                    <div>
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                            {{ $this::helpLabel('Por aprobar', $help['queue']) }}
                        </h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Tickets, mantenimientos y tareas entregados que esperan tu revisión.</p>
                    </div>
                </div>
                <x-filament::badge :color="$queue->isEmpty() ? 'gray' : 'warning'">{{ $queue->count() }}</x-filament::badge>
            </header>

            @if ($queue->isEmpty())
                <p class="rounded-lg bg-gray-50 px-4 py-6 text-center text-sm text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    No hay entregas esperando tu aprobación.
                </p>
            @else
                <ul class="divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($queue as $item)
                        <li wire:key="queue-{{ $item->key() }}" class="flex flex-col gap-3 py-3 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-filament::badge :color="$item->typeColor()" :icon="$item->typeIcon()" size="sm">{{ $item->typeLabel() }}</x-filament::badge>
                                    <span @class([
                                        'text-sm font-semibold text-gray-950 dark:text-white',
                                        'font-mono' => $item->type !== \App\Services\PendingWorkItem::TYPE_TASK,
                                    ])>{{ $item->reference }}</span>
                                    @if ($item->priorityLabel)
                                        <x-filament::badge :color="$item->priorityColor ?? 'gray'" icon="heroicon-m-flag" size="sm">{{ $item->priorityLabel }}</x-filament::badge>
                                    @endif
                                </div>
                                @if (filled($item->title))
                                    <p class="truncate text-sm text-gray-600 dark:text-gray-300">{{ $item->title }}</p>
                                @endif
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Entregado por <span class="font-medium text-gray-700 dark:text-gray-200">{{ $item->submittedByName ?? $item->assigneeName ?? 'Sin asignar' }}</span>
                                    @if ($item->submittedAt)
                                        · {{ $item->submittedAt->format('d/m/Y h:i a') }}
                                        · <span @class([
                                            'font-medium',
                                            'text-danger-600 dark:text-danger-400' => $item->submittedAt->lt(now()->subDay()),
                                            'text-gray-700 dark:text-gray-200' => ! $item->submittedAt->lt(now()->subDay()),
                                        ])>esperando hace {{ $item->submittedAt->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</span>
                                    @endif
                                </p>
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <x-filament::button tag="a" :href="$item->url" size="sm" color="gray" icon="heroicon-m-eye">
                                    Revisar
                                </x-filament::button>
                                {{ ($this->approveItemAction)(['type' => $item->type, 'id' => $item->id]) }}
                                {{ ($this->rejectItemAction)(['type' => $item->type, 'id' => $item->id]) }}
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Tabla por agente --}}
        <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <header class="flex items-center gap-3 p-5">
                <span class="flex size-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400">
                    <x-filament::icon icon="heroicon-o-user-group" class="size-5" />
                </span>
                <div>
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">Equipo</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Haz clic en una persona para ver sus pendientes.</p>
                </div>
            </header>

            @if ($team->isEmpty())
                <p class="border-t border-gray-100 px-5 py-8 text-center text-sm text-gray-500 dark:border-white/5 dark:text-gray-400">
                    No hay agentes ni técnicos activos en este alcance.
                </p>
            @else
                <div class="overflow-x-auto border-t border-gray-100 dark:border-white/5">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs text-gray-600 dark:bg-white/5 dark:text-gray-300">
                            <tr>
                                <th class="px-4 py-2.5 text-left font-semibold">
                                    <span class="inline-flex items-center gap-1">
                                        <button type="button" wire:click="sortTeam('name')" class="inline-flex items-center gap-1 hover:text-gray-950 dark:hover:text-white">
                                            Persona <span class="text-[0.65rem] opacity-60">{{ $sortArrow('name') }}</span>
                                        </button>
                                        {{ $this::helpLabel('', $help['agent']) }}
                                    </span>
                                </th>
                                @foreach ($columns as $column)
                                    {{-- Encabezados en dos líneas: con nowrap la tabla no cabía a 1280 px y «% a tiempo» quedaba cortada. --}}
                                    <th class="px-2 py-2.5 text-center align-bottom font-semibold leading-tight"
                                        @if ($sortState['column'] === $column['key']) aria-sort="{{ $sortState['direction'] === 'desc' ? 'descending' : 'ascending' }}" @endif>
                                        <span class="inline-flex items-center gap-1">
                                            <button type="button" wire:click="sortTeam('{{ $column['key'] }}')" class="inline-flex max-w-[6.5rem] items-center gap-1 text-balance hover:text-gray-950 dark:hover:text-white" title="Ordenar por {{ mb_strtolower($column['label']) }}">
                                                {{ $column['label'] }} <span class="text-[0.65rem] opacity-60">{{ $sortArrow($column['key']) }}</span>
                                            </button>
                                            {{ $this::helpLabel('', $column['help']) }}
                                        </span>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($team as $row)
                                @php($isSelected = $selectedAgent?->id === $row['user']->id)
                                <tr wire:key="agent-{{ $row['user']->id }}"
                                    wire:click="showAgent({{ $isSelected ? 'null' : $row['user']->id }})"
                                    @class([
                                        'cursor-pointer transition hover:bg-gray-50 dark:hover:bg-white/5',
                                        'bg-primary-50/60 dark:bg-primary-500/10' => $isSelected,
                                    ])>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-gray-950 dark:text-white">{{ $row['user']->name }}</p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ $row['role'] ?? 'Sin rol' }}@if ($isAdmin && $row['department']) · {{ $row['department'] }}@endif
                                        </p>
                                    </td>
                                    <td class="px-2 py-3 text-center tabular-nums text-gray-950 dark:text-white">{{ $row['open'] }}</td>
                                    <td @class([
                                        'px-2 py-3 text-center tabular-nums',
                                        'font-semibold text-danger-600 dark:text-danger-400' => $row['overdue'] > 0,
                                        'text-gray-400 dark:text-gray-500' => $row['overdue'] === 0,
                                    ])>{{ $row['overdue'] }}</td>
                                    <td @class([
                                        'px-2 py-3 text-center tabular-nums',
                                        'font-semibold text-amber-600 dark:text-amber-400' => $row['due_soon'] > 0,
                                        'text-gray-400 dark:text-gray-500' => $row['due_soon'] === 0,
                                    ])>{{ $row['due_soon'] }}</td>
                                    <td class="px-2 py-3 text-center tabular-nums text-gray-700 dark:text-gray-200">{{ $row['awaiting'] }}</td>
                                    <td @class([
                                        'px-2 py-3 text-center tabular-nums',
                                        'font-semibold text-rose-600 dark:text-rose-400' => $row['returned'] > 0,
                                        'text-gray-400 dark:text-gray-500' => $row['returned'] === 0,
                                    ])>{{ $row['returned'] }}</td>
                                    <td class="px-2 py-3 text-center tabular-nums text-gray-700 dark:text-gray-200">{{ $row['completed'] }}</td>
                                    <td class="px-2 py-3 text-center tabular-nums">
                                        @if ($row['on_time_percent'] === null)
                                            <span class="text-gray-400 dark:text-gray-500">—</span>
                                        @else
                                            <x-filament::badge size="sm" :color="\App\Filament\Support\SlaDefinitions::complianceColor($row['on_time_percent'])">
                                                {{ $row['on_time_percent'] }}%
                                            </x-filament::badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Detalle de un agente --}}
        @if ($agentDenied)
            <div class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                <x-filament::icon icon="heroicon-o-lock-closed" class="mt-0.5 size-5 shrink-0" />
                <p>No puedes ver los pendientes de esa persona: no está en tu equipo.</p>
            </div>
        @elseif ($selectedAgent)
            <section class="flex flex-col gap-4">
                <header class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Pendientes de {{ $selectedAgent->name }}</h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $agentItems->count() }} {{ $agentItems->count() === 1 ? 'pendiente' : 'pendientes' }}, del más urgente al menos urgente.</p>
                    </div>
                    <x-filament::button size="sm" color="gray" icon="heroicon-m-x-mark" wire:click="showAgent">
                        Cerrar detalle
                    </x-filament::button>
                </header>

                @include('filament.soporte.components.pending-work-list', [
                    'items' => $agentItems,
                    'emptyTitle' => 'Sin pendientes',
                    'emptyText' => $selectedAgent->name.' no tiene pendientes abiertos.',
                ])
            </section>
        @endif
    </div>
</x-filament-panels::page>
