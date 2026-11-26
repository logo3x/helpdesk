<x-filament-panels::page>

    {{-- Datos: nos apoyamos en $this->getViewData() para tener un
         solo lugar de cálculo (mismo bundle que consume el PDF). --}}
    @php($data = $this->getViewData())
    @php($kpi = $data['kpi'])
    @php($monthly = $data['monthly'])
    @php($reasons = $data['notCompletedReasons'])
    @php($byAgent = $data['byAgent'])
    @php($byManagementArea = $data['byManagementArea'] ?? [])
    @php($notCompleted = $data['notCompletedList'])
    @php($filterOptions = $data['filterOptions'] ?? [])
    @php($activeFilters = $data['activeFilters'] ?? [])

    {{-- Wrapper único para evitar MultipleRootElementsDetectedException
         en Livewire: todo el markup de la página queda dentro de este div.
         Los estilos .mr-report-root > * dan separación consistente entre
         secciones sin depender del build de Tailwind. --}}
    <div class="mr-report-root">

    <style>
        .mr-report-root > * { margin-bottom: 1.5rem; }
        .mr-report-root > *:last-child { margin-bottom: 0; }
        .mr-report-root > style { display: none; margin-bottom: 0; }
        .mr-grid { display: grid; gap: 1rem; grid-template-columns: repeat(2, 1fr); }
        @media (min-width: 900px) { .mr-grid { grid-template-columns: repeat(4, 1fr); } }

        .mr-card {
            background: white;
            border: 1px solid rgb(228 228 231);
            border-radius: 0.75rem;
            padding: 1.25rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
        }
        .dark .mr-card { background: rgb(24 24 27); border-color: rgb(63 63 70); }

        .mr-kpi-value { font-size: 2rem; font-weight: 700; line-height: 1; margin: 0.25rem 0; }
        .mr-kpi-label { font-size: 0.75rem; text-transform: uppercase; color: rgb(113 113 122); letter-spacing: 0.05em; }
        .mr-kpi-hint { font-size: 0.75rem; color: rgb(113 113 122); margin-top: 0.5rem; }

        .mr-kpi-success .mr-kpi-value { color: rgb(22 163 74); }
        .mr-kpi-danger  .mr-kpi-value { color: rgb(220 38 38); }
        .mr-kpi-warning .mr-kpi-value { color: rgb(217 119 6); }
        .mr-kpi-info    .mr-kpi-value { color: rgb(37 99 235); }

        .mr-section-title { font-size: 1rem; font-weight: 600; margin: 0 0 0.75rem 0; }

        /* mr-charts tiene margin-top aplicado por el flujo del root wrapper */
        .mr-charts { display: grid; gap: 1.5rem; grid-template-columns: 1fr; }
        @media (min-width: 1000px) { .mr-charts { grid-template-columns: 1.4fr 1fr; } }

        .mr-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
        .mr-table th, .mr-table td { text-align: left; padding: 0.5rem 0.75rem; border-bottom: 1px solid rgb(228 228 231); }
        .dark .mr-table th, .dark .mr-table td { border-color: rgb(63 63 70); }
        .mr-table th { background: rgb(244 244 245); font-weight: 600; text-transform: uppercase; font-size: 0.7rem; letter-spacing: 0.05em; }
        .dark .mr-table th { background: rgb(39 39 42); }
        .mr-table tr:hover td { background: rgb(250 250 250); }
        .dark .mr-table tr:hover td { background: rgb(39 39 42); }

        .mr-pie-wrap { position: relative; height: 280px; }

        .mr-status-badge {
            display: inline-block; padding: 0.125rem 0.5rem;
            border-radius: 9999px; font-size: 0.7rem; font-weight: 600;
        }
        .mr-status-cumplido    { background: rgb(220 252 231); color: rgb(22 101 52); }
        .mr-status-nocumplido  { background: rgb(254 226 226); color: rgb(153 27 27); }
        .mr-status-pendiente   { background: rgb(228 228 231); color: rgb(63 63 70); }
        .dark .mr-status-cumplido   { background: rgba(22, 163, 74, 0.15); color: rgb(134 239 172); }
        .dark .mr-status-nocumplido { background: rgba(220, 38, 38, 0.15); color: rgb(252 165 165); }
        .dark .mr-status-pendiente  { background: rgb(63 63 70); color: rgb(212 212 216); }
    </style>

    {{-- ── FILTROS ─────────────────────────────────────────────── --}}
    <x-filament::section
        icon="heroicon-o-funnel"
        icon-color="primary"
        collapsible
    >
        <x-slot name="heading">Filtros del informe</x-slot>
        <x-slot name="description">
            Ajusta uno o varios. El informe y el PDF se recalculan automáticamente con lo que elijas.
        </x-slot>

        <style>
            .mr-filters { display: grid; gap: 1rem; grid-template-columns: 1fr 1fr 1fr; }
            @media (max-width: 900px) { .mr-filters { grid-template-columns: 1fr 1fr; } }
            @media (max-width: 600px) { .mr-filters { grid-template-columns: 1fr; } }
            .mr-f-label {
                display: block;
                font-size: 0.75rem;
                font-weight: 600;
                color: rgb(82 82 91);
                margin-bottom: 0.35rem;
                text-transform: uppercase;
                letter-spacing: 0.05em;
            }
            .dark .mr-f-label { color: rgb(161 161 170); }
            .mr-f-select {
                width: 100%;
                padding: 0.5rem 2rem 0.5rem 0.75rem;
                border: 1px solid rgb(212 212 216);
                border-radius: 0.5rem;
                background: white;
                font-size: 0.875rem;
                color: rgb(24 24 27);
                box-shadow: 0 1px 2px rgba(0,0,0,0.03);
                -webkit-appearance: none;
                -moz-appearance: none;
                appearance: none;
                background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='none' viewBox='0 0 24 24' stroke='currentColor'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
                background-repeat: no-repeat;
                background-position: right 0.6rem center;
                background-size: 1rem;
            }
            .mr-f-select:focus {
                outline: 2px solid rgb(14 165 233);
                outline-offset: -1px;
                border-color: rgb(14 165 233);
            }
            .dark .mr-f-select {
                background-color: rgb(39 39 42);
                border-color: rgb(63 63 70);
                color: rgb(228 228 231);
            }
            .mr-f-chips {
                display: flex;
                flex-wrap: wrap;
                gap: 0.4rem;
                margin-top: 1rem;
                padding-top: 0.75rem;
                border-top: 1px dashed rgb(228 228 231);
                font-size: 0.75rem;
            }
            .dark .mr-f-chips { border-top-color: rgb(63 63 70); }
            .mr-chip {
                display: inline-flex;
                align-items: center;
                gap: 0.25rem;
                padding: 0.15rem 0.6rem;
                background: rgb(239 246 255);
                color: rgb(29 78 216);
                border-radius: 9999px;
                font-weight: 500;
            }
            .dark .mr-chip { background: rgba(59, 130, 246, 0.15); color: rgb(147 197 253); }
            .mr-chip b { font-weight: 700; }
            .mr-range {
                color: rgb(113 113 122);
                font-size: 0.75rem;
                margin-top: 0.5rem;
                font-style: italic;
            }
        </style>

        <div class="mr-filters">
            <div>
                <label class="mr-f-label">Ventana</label>
                <select wire:model.live="window" class="mr-f-select">
                    <option value="30">Últimos 30 días</option>
                    <option value="90">Últimos 90 días</option>
                    <option value="180">Últimos 180 días</option>
                    <option value="365">Último año</option>
                </select>
            </div>
            <div>
                <label class="mr-f-label">Gerencia</label>
                <select wire:model.live="managementArea" class="mr-f-select">
                    <option value="">Todas las gerencias</option>
                    @foreach ($filterOptions['managementAreas'] ?? [] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mr-f-label">Proyecto / Contrato</label>
                <select wire:model.live="projectId" class="mr-f-select">
                    <option value="">Todos los proyectos</option>
                    @foreach ($filterOptions['projects'] ?? [] as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mr-f-label">Zona</label>
                <select wire:model.live="locationZone" class="mr-f-select">
                    <option value="">Todas las zonas</option>
                    @foreach ($filterOptions['zones'] ?? [] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mr-f-label">Campo</label>
                <select wire:model.live="fieldName" class="mr-f-select">
                    <option value="">Todos los campos</option>
                    @foreach ($filterOptions['fields'] ?? [] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mr-f-label">Agente</label>
                <select wire:model.live="agentId" class="mr-f-select">
                    <option value="">Todos los agentes</option>
                    @foreach ($filterOptions['agents'] ?? [] as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mr-range">
            Periodo analizado: {{ $data['from']->translatedFormat('d M Y') }} — {{ $data['to']->translatedFormat('d M Y') }}
        </div>

        @if (! empty($activeFilters))
            <div class="mr-f-chips">
                <span style="color: rgb(113 113 122); font-weight: 500;">Filtros activos:</span>
                @foreach ($activeFilters as $label => $value)
                    <span class="mr-chip">{{ $label }}: <b>{{ $value }}</b></span>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    {{-- KPIs --}}
    <div class="mr-grid">
        <div class="mr-card mr-kpi-info">
            <div class="mr-kpi-label">Total programados</div>
            <div class="mr-kpi-value">{{ $kpi['total'] }}</div>
            <div class="mr-kpi-hint">En la ventana seleccionada</div>
        </div>
        <div class="mr-card mr-kpi-success">
            <div class="mr-kpi-label">Cumplidos</div>
            <div class="mr-kpi-value">{{ $kpi['cumplidos'] }}</div>
            <div class="mr-kpi-hint">{{ $kpi['compliance_pct'] !== null ? $kpi['compliance_pct'].'% de cumplimiento' : 'Sin datos' }}</div>
        </div>
        <div class="mr-card mr-kpi-danger">
            <div class="mr-kpi-label">No cumplidos</div>
            <div class="mr-kpi-value">{{ $kpi['no_cumplidos'] }}</div>
            <div class="mr-kpi-hint">Reportados con motivo</div>
        </div>
        <div class="mr-card mr-kpi-warning">
            <div class="mr-kpi-label">Vencidos sin cerrar</div>
            <div class="mr-kpi-value">{{ $kpi['vencidos'] }}</div>
            <div class="mr-kpi-hint">Pendientes con fecha pasada{{ ($kpi['por_aprobar'] ?? 0) > 0 ? ' · '.$kpi['por_aprobar'].' por aprobar' : '' }}</div>
        </div>
    </div>

    {{-- Charts row: estado + razones (torta) --}}
    @php($statusTotals = [
        'Cumplidos' => collect($monthly)->sum('cumplidos'),
        'No cumplidos' => collect($monthly)->sum('no_cumplidos'),
        'Pendientes' => collect($monthly)->sum('pendientes'),
        'Por aprobar' => collect($monthly)->sum('por_aprobar'),
    ])
    <div class="mr-charts">
        {{-- Distribución por estado --}}
        <div class="mr-card">
            <h3 class="mr-section-title">Distribución por estado</h3>
            @if(empty($monthly))
                <p class="text-sm text-gray-500">No hay datos en esta ventana.</p>
            @else
                <div class="mr-pie-wrap"><canvas id="mr-status-pie"></canvas></div>

                @if(count($monthly) > 1)
                    <table class="mr-table" style="margin-top: 1rem;">
                        <thead>
                            <tr>
                                <th>Mes</th>
                                <th style="text-align:right;">Cumplidos</th>
                                <th style="text-align:right;">No cumplidos</th>
                                <th style="text-align:right;">Pendientes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($monthly as $month => $row)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->translatedFormat('M Y') }}</td>
                                    <td style="text-align:right;">{{ $row['cumplidos'] }}</td>
                                    <td style="text-align:right;">{{ $row['no_cumplidos'] }}</td>
                                    <td style="text-align:right;">{{ $row['pendientes'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            @endif
        </div>

        {{-- Razones de no cumplimiento --}}
        <div class="mr-card">
            <h3 class="mr-section-title">Top razones de no cumplimiento</h3>
            @if(empty($reasons))
                <p class="text-sm text-gray-500">Sin registros de "no cumplido" en esta ventana.</p>
            @else
                <div class="mr-pie-wrap"><canvas id="mr-reasons-pie"></canvas></div>
            @endif
        </div>
    </div>

    {{-- Nueva: cumplimiento por gerencia --}}
    @if (! empty($byManagementArea))
        <div class="mr-card" style="margin-top: 1.5rem;">
            <h3 class="mr-section-title">Cumplimiento por gerencia</h3>
            <table class="mr-table">
                <thead>
                    <tr>
                        <th>Gerencia</th>
                        <th style="text-align:right;">Programados</th>
                        <th style="text-align:right;">Cumplidos</th>
                        <th style="text-align:right;">Cumplimiento</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($byManagementArea as $area)
                        <tr>
                            <td><strong>{{ $area['label'] }}</strong></td>
                            <td style="text-align:right;">{{ $area['total'] }}</td>
                            <td style="text-align:right;">{{ $area['cumplidos'] }}</td>
                            <td style="text-align:right;">
                                @php($p = $area['compliance_pct'])
                                <span style="font-weight: 600; color: {{ $p >= 90 ? 'rgb(22 163 74)' : ($p >= 70 ? 'rgb(217 119 6)' : 'rgb(220 38 38)') }};">
                                    {{ $p }}%
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Ranking por agente --}}
    <div class="mr-card" style="margin-top: 1.5rem;">
        <h3 class="mr-section-title">Ranking por agente</h3>
        @if(empty($byAgent))
            <p class="text-sm text-gray-500">Aún no hay mantenimientos asignados en esta ventana.</p>
        @else
            <table class="mr-table">
                <thead>
                    <tr>
                        <th>Agente</th>
                        <th style="text-align:right;">Total</th>
                        <th style="text-align:right;">Cumplidos</th>
                        <th style="text-align:right;">No cumplidos</th>
                        <th style="text-align:right;">Pendientes</th>
                        <th style="text-align:right;">% Cumpl.</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($byAgent as $row)
                        <tr>
                            <td>{{ $row['agent_name'] }}</td>
                            <td style="text-align:right;">{{ $row['total'] }}</td>
                            <td style="text-align:right;">{{ $row['cumplidos'] }}</td>
                            <td style="text-align:right;">{{ $row['no_cumplidos'] }}</td>
                            <td style="text-align:right;">{{ $row['pendientes'] }}</td>
                            <td style="text-align:right; font-weight:600;">
                                @php($c = $row['compliance_pct'])
                                <span style="color: {{ $c >= 90 ? 'rgb(22 163 74)' : ($c >= 70 ? 'rgb(217 119 6)' : 'rgb(220 38 38)') }};">
                                    {{ $c }}%
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Drill-down: no cumplidos --}}
    <div class="mr-card" style="margin-top: 1.5rem;">
        <h3 class="mr-section-title">Mantenimientos no cumplidos — detalle</h3>
        @if(empty($notCompleted))
            <p class="text-sm text-gray-500">✅ No hay mantenimientos marcados como "no cumplido" en esta ventana.</p>
        @else
            <table class="mr-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Activo</th>
                        <th>Tipo</th>
                        <th>Agente</th>
                        <th>Motivo</th>
                        <th>Cerrado el</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($notCompleted as $row)
                        <tr>
                            <td>{{ $row['scheduled_at'] }}</td>
                            <td>#{{ $row['id'] }} · {{ $row['asset_tag'] }}</td>
                            <td><span class="mr-status-badge mr-status-pendiente">{{ $row['asset_type'] }}</span></td>
                            <td>{{ $row['agent_name'] }}</td>
                            <td>{{ $row['reason'] }}</td>
                            <td>{{ $row['closed_at'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Chart.js CDN (mismo patrón que ChatbotMetrics) --}}
    @if(!empty($monthly) || !empty($reasons))
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
        <script>
            (function() {
                // Muestra "n (x%)" en el tooltip de cada porción.
                const tooltipWithPercent = {
                    callbacks: {
                        label: (ctx) => {
                            const total = ctx.dataset.data.reduce((a, b) => a + b, 0) || 1;
                            return ` ${ctx.label}: ${ctx.parsed} (${Math.round(ctx.parsed / total * 100)}%)`;
                        },
                    },
                };

                const pieOptions = {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom' }, tooltip: tooltipWithPercent },
                };

                const statusEl = document.getElementById('mr-status-pie');
                if (statusEl) {
                    if (window.mrStatusChart) { window.mrStatusChart.destroy(); }
                    window.mrStatusChart = new Chart(statusEl, {
                        type: 'pie',
                        data: {
                            labels: @json(array_keys($statusTotals)),
                            datasets: [{
                                data: @json(array_values($statusTotals)),
                                backgroundColor: ['rgb(22 163 74)', 'rgb(220 38 38)', 'rgb(161 161 170)', 'rgb(217 119 6)'],
                            }],
                        },
                        options: pieOptions,
                    });
                }

                const reasonsEl = document.getElementById('mr-reasons-pie');
                if (reasonsEl) {
                    if (window.mrReasonsChart) { window.mrReasonsChart.destroy(); }
                    window.mrReasonsChart = new Chart(reasonsEl, {
                        type: 'pie',
                        data: {
                            labels: @json(collect($reasons)->map(fn ($r) => \Illuminate\Support\Str::limit($r['reason'], 40))->all()),
                            datasets: [{
                                data: @json(collect($reasons)->pluck('count')->all()),
                                backgroundColor: [
                                    'rgb(220 38 38)', 'rgb(234 88 12)', 'rgb(217 119 6)', 'rgb(202 138 4)', 'rgb(101 163 13)',
                                    'rgb(13 148 136)', 'rgb(37 99 235)', 'rgb(124 58 237)', 'rgb(219 39 119)', 'rgb(113 113 122)',
                                ],
                            }],
                        },
                        options: pieOptions,
                    });
                }
            })();
        </script>
    @endif

    </div>{{-- /.mr-report-root --}}
</x-filament-panels::page>
