{{--
    Lista de pendientes (App\Services\PendingWorkItem) compartida por
    "Mis pendientes" y el detalle de un agente en "Pendientes del equipo".

    Variables: $items (Collection<PendingWorkItem>), $emptyTitle, $emptyText.
--}}
@if ($items->isEmpty())
    <div class="flex flex-col items-center gap-3 rounded-xl bg-white px-6 py-12 text-center shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <span class="flex size-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
            <x-filament::icon icon="heroicon-o-check-circle" class="size-6" />
        </span>
        <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ $emptyTitle ?? 'Todo al día' }}</h3>
        <p class="max-w-md text-sm text-gray-500 dark:text-gray-400">{{ $emptyText ?? 'No hay pendientes con este filtro.' }}</p>
    </div>
@else
    <ul class="flex flex-col gap-3">
        @foreach ($items as $item)
            @php($tone = $item->deadlineTone())
            <li wire:key="pending-{{ $item->key() }}" @class([
                'rounded-xl bg-white p-4 shadow-sm ring-1 dark:bg-gray-900',
                'ring-danger-300 dark:ring-danger-500/40' => $item->isReturned || $item->isOverdue,
                'ring-amber-300 dark:ring-amber-500/40' => ! $item->isReturned && ! $item->isOverdue && $item->isDueSoon,
                'ring-gray-950/5 dark:ring-white/10' => ! $item->isReturned && ! $item->isOverdue && ! $item->isDueSoon,
            ])>
                <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-filament::badge :color="$item->typeColor()" :icon="$item->typeIcon()" size="sm">
                                {{ $item->typeLabel() }}
                            </x-filament::badge>
                            <x-filament::badge :color="$item->statusColor" size="sm">
                                {{ $item->statusLabel }}
                            </x-filament::badge>
                            @if ($item->priorityLabel)
                                <x-filament::badge :color="$item->priorityColor ?? 'gray'" icon="heroicon-m-flag" size="sm">
                                    {{ $item->priorityLabel }}
                                </x-filament::badge>
                            @endif
                        </div>

                        <div class="min-w-0">
                            <p @class([
                                'truncate text-sm font-semibold text-gray-950 dark:text-white',
                                'font-mono' => in_array($item->type, [\App\Services\PendingWorkItem::TYPE_TICKET, \App\Services\PendingWorkItem::TYPE_MAINTENANCE], true),
                            ])>{{ $item->reference }}</p>
                            @if (filled($item->title))
                                <p class="truncate text-sm text-gray-600 dark:text-gray-300">{{ $item->title }}</p>
                            @endif
                        </div>

                        @if ($item->conditions !== [])
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($item->conditions as $condition)
                                    <x-filament::badge :color="$condition['color']" :icon="$condition['icon']" size="sm" class="max-w-full whitespace-normal text-left">
                                        {{ $condition['label'] }}
                                    </x-filament::badge>
                                @endforeach
                            </div>
                        @endif

                        @if ($item->progressPercent !== null)
                            <div class="flex max-w-xs items-center gap-2">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" role="progressbar" aria-valuenow="{{ $item->progressPercent }}" aria-valuemin="0" aria-valuemax="100">
                                    <div class="h-full rounded-full bg-primary-500" style="width: {{ max(0, min(100, $item->progressPercent)) }}%"></div>
                                </div>
                                <span class="text-xs tabular-nums text-gray-500 dark:text-gray-400">{{ $item->progressPercent }}%</span>
                            </div>
                        @endif
                    </div>

                    <div class="flex shrink-0 items-center justify-between gap-4 md:flex-col md:items-end">
                        <div class="text-left md:text-right">
                            @if ($item->deadline)
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $item->deadlineLabel }}</p>
                                <p class="text-sm font-medium text-gray-950 dark:text-white">
                                    {{ $item->type === \App\Services\PendingWorkItem::TYPE_MAINTENANCE ? $item->deadline->format('d/m/Y') : $item->deadline->format('d/m/Y h:i a') }}
                                </p>
                                <p @class([
                                    'text-xs font-medium',
                                    'text-danger-600 dark:text-danger-400' => $tone === 'danger',
                                    'text-amber-600 dark:text-amber-400' => $tone === 'warning',
                                    'text-gray-500 dark:text-gray-400' => $tone === 'gray',
                                ])>
                                    @if ($item->isOverdue)
                                        Vencido {{ $item->deadline->diffForHumans() }}
                                    @elseif ($item->deadline->isPast())
                                        Fecha pasada {{ $item->deadline->diffForHumans() }}
                                    @else
                                        Vence {{ $item->deadline->diffForHumans() }}
                                    @endif
                                </p>
                            @else
                                <p class="text-xs text-gray-500 dark:text-gray-400">Sin fecha límite</p>
                            @endif
                        </div>

                        <x-filament::button tag="a" :href="$item->url" size="sm" color="gray" icon="heroicon-m-arrow-top-right-on-square">
                            Abrir
                        </x-filament::button>
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
@endif
