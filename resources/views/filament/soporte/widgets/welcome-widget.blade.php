<x-filament-widgets::widget>
    @php
        $data = $this->getViewData();
        // Color de la línea de estado de cada tarjeta. El borde y el fondo
        // son iguales en todas para que el bloque se vea uniforme.
        $toneColors = [
            'danger' => '#fca5a5',
            'warning' => '#fcd34d',
            'success' => '#86efac',
            'muted' => '#94a3b8',
        ];
    @endphp

    <div style="overflow:hidden; border-radius:1rem; box-shadow:0 2px 8px rgba(0,0,0,.15); background:linear-gradient(135deg,#1e293b 0%,#334155 100%); border:1px solid rgba(255,255,255,.08);">

        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:1rem; padding:1.25rem 1.5rem;">

            {{-- Saludo --}}
            <div style="display:flex; align-items:center; gap:1rem;">
                <div style="width:3rem; height:3rem; border-radius:50%; background:rgba(255,255,255,.12); border:2px solid rgba(255,255,255,.2); display:flex; align-items:center; justify-content:center; font-size:1.25rem; font-weight:700; color:#fff; flex-shrink:0;">
                    {{ mb_strtoupper(mb_substr($data['firstName'], 0, 1)) }}
                </div>
                <div>
                    <p style="font-size:.7rem; font-weight:600; text-transform:uppercase; letter-spacing:.1em; color:#94a3b8; margin:0 0 2px;">
                        {{ $data['greeting'] }}
                    </p>
                    <h2 style="font-size:1.25rem; font-weight:700; color:#fff; margin:0; line-height:1.2;">
                        {{ $data['firstName'] }}
                    </h2>
                    <p style="font-size:.75rem; color:#94a3b8; margin:2px 0 0;">
                        {{ $data['roleLabel'] }}
                        @if ($data['fullName'] !== $data['firstName'])
                            · {{ $data['fullName'] }}
                        @endif
                    </p>
                </div>
            </div>

            {{-- Tarjetas: mismo tamaño y estilo; toda la tarjeta es el enlace --}}
            <div style="display:grid; grid-template-columns:repeat(auto-fit, 8.5rem); gap:.75rem; justify-content:end; flex:1 1 auto;">
                @foreach ($data['tiles'] as $tile)
                    <a href="{{ $tile['url'] }}"
                       style="display:flex; flex-direction:column; gap:.35rem; padding:.7rem .85rem; border-radius:.75rem; border:1px solid rgba(255,255,255,.14); background:rgba(255,255,255,.07); color:#fff; text-decoration:none; transition:background .15s, border-color .15s;"
                       onmouseover="this.style.background='rgba(255,255,255,.14)'; this.style.borderColor='rgba(255,255,255,.28)'"
                       onmouseout="this.style.background='rgba(255,255,255,.07)'; this.style.borderColor='rgba(255,255,255,.14)'">
                        <span style="display:flex; align-items:center; justify-content:space-between; gap:.5rem;">
                            <span style="font-size:1.5rem; font-weight:700; line-height:1;">{{ $tile['count'] }}</span>
                            @svg($tile['icon'], '', ['style' => 'width:1.1rem;height:1.1rem;opacity:.7;flex-shrink:0'])
                        </span>
                        <span style="font-size:.72rem; color:#cbd5e1; line-height:1.2;">{{ $tile['label'] }}</span>
                        <span style="display:flex; align-items:center; gap:.35rem; font-size:.68rem; font-weight:600; color:{{ $toneColors[$tile['tone']] }};">
                            <span style="width:.4rem; height:.4rem; border-radius:50%; background:currentColor; flex-shrink:0;"></span>
                            {{ $tile['note'] }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Fecha --}}
        <div style="border-top:1px solid rgba(255,255,255,.08); padding:.4rem 1.5rem; font-size:.7rem; color:#64748b;">
            {{ now()->translatedFormat('l, d \d\e F \d\e Y') }}
        </div>
    </div>
</x-filament-widgets::widget>
