{{--
    Detalle de visitas del periodo (ADR-017). Lo abre la tarjeta «Visitas a la tienda» del inicio.
    Solo cifras anónimas: no hay datos personales de los visitantes.
--}}
@php
    /** @var array{visits: int, visitors: int, pages: int, pages_per_visit: string, from_sellers: int, sellers: list<array{name: string, code: ?string, visits: int, visitors: int, orders: int}>, sources: list<array{label: string, visits: int}>, mobile: int, desktop: int, landings: list<array{label: string, visits: int}>, peak_hour: ?int} $detail */
    $n = fn (int $value) => number_format($value, 0, ',', '.');
    $total = max(1, $detail['visits']);
    $pct = fn (int $value) => (int) round($value * 100 / $total);
    $others = $detail['visits'] - $detail['from_sellers'];
    $hour = $detail['peak_hour'];
    $hourLabel = $hour === null ? '—' : sprintf('%d:00 %s', $hour % 12 === 0 ? 12 : $hour % 12, $hour < 12 ? 'a. m.' : 'p. m.');
@endphp

<style>
    .icz-vd { display: grid; gap: 1.25rem; font-size: 0.875rem; }
    .icz-vd-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
    @media (min-width: 640px) { .icz-vd-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .icz-vd-kpi { border-radius: 0.75rem; padding: 0.75rem 0.875rem; background: color-mix(in oklab, var(--gray-500) 8%, transparent); }
    .icz-vd-kpi b { display: block; font-size: 1.375rem; line-height: 1.2; font-family: 'Sora', 'Inter', sans-serif; letter-spacing: -0.02em; }
    .icz-vd-kpi span { color: var(--gray-500); font-size: 0.75rem; }
    .icz-vd h3 { font-weight: 600; margin-bottom: 0.5rem; display: flex; justify-content: space-between; gap: 0.5rem; }
    .icz-vd h3 small { font-weight: 500; color: var(--gray-500); }
    .icz-vd-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0.25rem 0.75rem; padding: 0.375rem 0; }
    .icz-vd-row + .icz-vd-row { border-top: 1px solid color-mix(in oklab, var(--gray-500) 15%, transparent); }
    .icz-vd-row .val { text-align: end; font-variant-numeric: tabular-nums; font-weight: 600; }
    .icz-vd-row .sub { color: var(--gray-500); font-size: 0.75rem; }
    .icz-vd-bar { grid-column: 1 / -1; height: 4px; border-radius: 9999px; background: color-mix(in oklab, var(--gray-500) 12%, transparent); overflow: hidden; }
    .icz-vd-bar i { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, var(--primary-500), var(--primary-400)); }
    .icz-vd-split { display: flex; height: 0.625rem; border-radius: 9999px; overflow: hidden; background: color-mix(in oklab, var(--gray-500) 12%, transparent); }
    .icz-vd-split i { display: block; height: 100%; }
    .icz-vd-legend { display: flex; flex-wrap: wrap; gap: 1rem; margin-top: 0.5rem; color: var(--gray-500); font-size: 0.75rem; }
    .icz-vd-legend b { color: var(--gray-950); font-weight: 600; }
    .dark .icz-vd-legend b { color: white; }
    .icz-vd-dot { display: inline-block; width: 0.5rem; height: 0.5rem; border-radius: 9999px; margin-inline-end: 0.375rem; }
    .icz-vd-empty { color: var(--gray-500); padding: 0.5rem 0; }
    .icz-vd-note { border-radius: 0.75rem; padding: 0.75rem 0.875rem; background: color-mix(in oklab, var(--primary-500) 10%, transparent); }
</style>

<div class="icz-vd">
    <div class="icz-vd-kpis">
        <div class="icz-vd-kpi"><b>{{ $n($detail['visits']) }}</b><span>visitas (entradas)</span></div>
        <div class="icz-vd-kpi"><b>{{ $n($detail['visitors']) }}</b><span>visitantes distintos</span></div>
        <div class="icz-vd-kpi"><b>{{ str_replace('.', ',', $detail['pages_per_visit']) }}</b><span>páginas por visita</span></div>
        <div class="icz-vd-kpi"><b>{{ $hourLabel }}</b><span>hora con más visitas</span></div>
    </div>

    <section>
        <h3>De dónde llegan <small>{{ $n($detail['visits']) }} visitas</small></h3>
        <div class="icz-vd-split" role="img" aria-label="Visitas por enlace de vendedor frente a otras visitas">
            <i style="width: {{ $pct($detail['from_sellers']) }}%; background: var(--primary-500)"></i>
            <i style="width: {{ $pct($others) }}%; background: var(--gray-400)"></i>
        </div>
        <div class="icz-vd-legend">
            <span><span class="icz-vd-dot" style="background: var(--primary-500)"></span>Enlaces de vendedores <b>{{ $n($detail['from_sellers']) }}</b> · {{ $pct($detail['from_sellers']) }} %</span>
            <span><span class="icz-vd-dot" style="background: var(--gray-400)"></span>Otras visitas <b>{{ $n($others) }}</b> · {{ $pct($others) }} %</span>
        </div>
    </section>

    <section>
        <h3>Vendedores <small>visitas por su enlace</small></h3>
        @forelse ($detail['sellers'] as $seller)
            <div class="icz-vd-row">
                <div>
                    {{ $seller['name'] }}
                    <div class="sub">{{ $n($seller['visitors']) }} visitantes · {{ $n($seller['orders']) }} {{ $seller['orders'] === 1 ? 'pedido' : 'pedidos' }}{{ $seller['code'] ? ' · '.$seller['code'] : '' }}</div>
                </div>
                <div class="val">{{ $n($seller['visits']) }}</div>
                <div class="icz-vd-bar"><i style="width: {{ $pct($seller['visits']) }}%"></i></div>
            </div>
        @empty
            <p class="icz-vd-empty">Ningún vendedor ha traído visitas en este periodo.</p>
        @endforelse
    </section>

    <section>
        <h3>Otras visitas <small>por origen</small></h3>
        @forelse ($detail['sources'] as $source)
            <div class="icz-vd-row">
                <div>{{ $source['label'] }}</div>
                <div class="val">{{ $n($source['visits']) }}</div>
                <div class="icz-vd-bar"><i style="width: {{ $pct($source['visits']) }}%"></i></div>
            </div>
        @empty
            <p class="icz-vd-empty">Sin otras visitas en este periodo.</p>
        @endforelse
    </section>

    <section>
        <h3>Dispositivo</h3>
        <div class="icz-vd-split" role="img" aria-label="Visitas desde celular frente a computador">
            <i style="width: {{ $pct($detail['mobile']) }}%; background: var(--primary-500)"></i>
            <i style="width: {{ $pct($detail['desktop']) }}%; background: var(--gray-400)"></i>
        </div>
        <div class="icz-vd-legend">
            <span><span class="icz-vd-dot" style="background: var(--primary-500)"></span>Celular <b>{{ $n($detail['mobile']) }}</b> · {{ $pct($detail['mobile']) }} %</span>
            <span><span class="icz-vd-dot" style="background: var(--gray-400)"></span>Computador <b>{{ $n($detail['desktop']) }}</b> · {{ $pct($detail['desktop']) }} %</span>
        </div>
    </section>

    <section>
        <h3>Página por la que entran</h3>
        @forelse ($detail['landings'] as $landing)
            <div class="icz-vd-row">
                <div>{{ $landing['label'] }}</div>
                <div class="val">{{ $n($landing['visits']) }}</div>
                <div class="icz-vd-bar"><i style="width: {{ $pct($landing['visits']) }}%"></i></div>
            </div>
        @empty
            <p class="icz-vd-empty">Sin visitas en este periodo.</p>
        @endforelse
    </section>

    <p class="icz-vd-note">
        No se cuentan robots, ni el personal, ni vendedores, proveedores o mensajeros con sesión iniciada.
        Las visitas son anónimas: no guardamos datos personales de quien entra.
    </p>
</div>
