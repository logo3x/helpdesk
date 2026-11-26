<x-filament-panels::page>
    @php
        $cards = [
            ['key' => 'overdue', 'label' => 'Vencidos', 'caption' => 'La fecha límite ya pasó', 'icon' => 'heroicon-o-exclamation-triangle',
                'tone' => 'bg-danger-50 text-danger-600 dark:bg-danger-500/10 dark:text-danger-400', 'ring' => 'ring-danger-300 dark:ring-danger-500/40'],
            ['key' => 'due_soon', 'label' => 'Vencen en 48 h', 'caption' => 'Atiéndelos pronto', 'icon' => 'heroicon-o-clock',
                'tone' => 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400', 'ring' => 'ring-amber-300 dark:ring-amber-500/40'],
            ['key' => 'awaiting', 'label' => 'Por aprobar', 'caption' => 'Esperando al coordinador', 'icon' => 'heroicon-o-hand-raised',
                'tone' => 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-400', 'ring' => 'ring-gray-950/5 dark:ring-white/10'],
            ['key' => 'returned', 'label' => 'Devueltos', 'caption' => 'Requieren corrección', 'icon' => 'heroicon-o-arrow-uturn-left',
                'tone' => 'bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400', 'ring' => 'ring-danger-300 dark:ring-danger-500/40'],
        ];
    @endphp

    <div class="flex flex-col gap-6">
        {{-- Tarjetas resumen --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($cards as $card)
                @php($value = $summary[$card['key']] ?? 0)
                <section @class([
                    'flex items-center gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 dark:bg-gray-900',
                    $card['ring'] => $value > 0,
                    'ring-gray-950/5 dark:ring-white/10' => $value === 0,
                ])>
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-lg {{ $card['tone'] }}">
                        <x-filament::icon :icon="$card['icon']" class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-300">
                            {{ $this::helpLabel($card['label'], $help[$card['key']]) }}
                        </p>
                        <p class="text-2xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ $value }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $card['caption'] }}</p>
                    </div>
                </section>
            @endforeach
        </div>

        {{-- Filtros --}}
        <div class="flex flex-col gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 lg:flex-row lg:items-center lg:justify-between dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar por tipo">
                <span class="mr-1 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Tipo</span>
                @foreach ($typeFilters as $value => $label)
                    <button type="button" wire:click="setType('{{ $value }}')" aria-pressed="{{ $activeType === $value ? 'true' : 'false' }}" @class([
                        'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-medium transition',
                        'bg-primary-600 text-white shadow-sm dark:bg-primary-500' => $activeType === $value,
                        'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10' => $activeType !== $value,
                    ])>
                        {{ $label }}
                        <span class="text-xs tabular-nums opacity-75">{{ $typeCounts[$value] ?? 0 }}</span>
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar por estado">
                <span class="mr-1 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Estado</span>
                @foreach ($stateFilters as $value => $label)
                    <button type="button" wire:click="setState('{{ $value }}')" aria-pressed="{{ $activeState === $value ? 'true' : 'false' }}" @class([
                        'rounded-full px-3 py-1 text-sm font-medium transition',
                        'bg-primary-600 text-white shadow-sm dark:bg-primary-500' => $activeState === $value,
                        'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10' => $activeState !== $value,
                    ])>
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Lista unificada --}}
        <div wire:loading.class="opacity-60" class="transition">
            @include('filament.soporte.components.pending-work-list', [
                'items' => $items,
                'emptyTitle' => ($typeCounts['all'] ?? 0) === 0 ? 'Todo al día' : 'Nada con este filtro',
                'emptyText' => ($typeCounts['all'] ?? 0) === 0
                    ? 'No tienes tickets, mantenimientos, tareas ni artículos pendientes. Buen trabajo.'
                    : 'Prueba con otro tipo o estado para ver el resto de tus pendientes.',
            ])
        </div>
    </div>
</x-filament-panels::page>
