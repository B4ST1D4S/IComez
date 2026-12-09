@php($insights = $this->insights())
{{-- Radar del inicio (ADR-017): lo que necesita atención, calculado solo. --}}
<x-filament-widgets::widget>
    <style>
        .icz-radar { position: relative; overflow: hidden; border-radius: 1.25rem; padding: 1.5rem; color: #fff;
            background: radial-gradient(40rem 18rem at 100% 0%, color-mix(in oklab, var(--primary-500) 55%, transparent), transparent 70%),
                        radial-gradient(30rem 16rem at 0% 100%, color-mix(in oklab, var(--primary-700) 45%, transparent), transparent 70%),
                        var(--gray-950); }
        .icz-radar-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .icz-radar-title { font-family: 'Sora', 'Inter', sans-serif; font-size: 1.35rem; font-weight: 600; letter-spacing: -.02em; }
        .icz-radar-sub { margin-top: .2rem; font-size: .85rem; color: rgb(255 255 255 / .65); }
        .icz-radar-pulse { position: relative; display: inline-grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: 999px; background: rgb(255 255 255 / .08); }
        .icz-radar-pulse::before, .icz-radar-pulse::after { content: ''; position: absolute; inset: 0; border-radius: 999px; border: 1px solid color-mix(in oklab, var(--primary-400) 70%, transparent); animation: icz-ping 2.4s ease-out infinite; }
        .icz-radar-pulse::after { animation-delay: 1.2s; }
        @keyframes icz-ping { from { transform: scale(.7); opacity: 1 } to { transform: scale(1.6); opacity: 0 } }
        @media (prefers-reduced-motion: reduce) { .icz-radar-pulse::before, .icz-radar-pulse::after { animation: none; } }
        .icz-radar-grid { display: grid; gap: .75rem; margin-top: 1.25rem; grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr)); }
        .icz-insight { display: flex; gap: .8rem; border-radius: 1rem; padding: .9rem 1rem; background: rgb(255 255 255 / .06); border: 1px solid rgb(255 255 255 / .09); backdrop-filter: blur(8px); }
        .icz-insight-icon { flex: none; display: grid; place-items: center; width: 2.1rem; height: 2.1rem; border-radius: .7rem; }
        .icz-insight-icon svg { width: 1.15rem; height: 1.15rem; }
        .icz-tone-danger .icz-insight-icon { background: color-mix(in oklab, var(--danger-500) 25%, transparent); color: var(--danger-300); }
        .icz-tone-warning .icz-insight-icon { background: color-mix(in oklab, var(--warning-500) 25%, transparent); color: var(--warning-300); }
        .icz-tone-info .icz-insight-icon { background: color-mix(in oklab, var(--info-500) 25%, transparent); color: var(--info-300); }
        .icz-tone-success .icz-insight-icon { background: color-mix(in oklab, var(--success-500) 25%, transparent); color: var(--success-300); }
        .icz-insight-title { font-weight: 600; font-size: .9rem; line-height: 1.3; }
        .icz-insight-body { margin-top: .25rem; font-size: .8rem; line-height: 1.45; color: rgb(255 255 255 / .7); }
        .icz-insight-cta { display: inline-flex; margin-top: .55rem; font-size: .78rem; font-weight: 600; color: var(--primary-300); }
        .icz-insight-cta:hover { text-decoration: underline; }
        .icz-radar-empty { margin-top: 1.25rem; display: flex; align-items: center; gap: .6rem; font-size: .9rem; color: rgb(255 255 255 / .8); }
    </style>

    <section class="icz-radar">
        <div class="icz-radar-head">
            <div style="display:flex;align-items:center;gap:.9rem">
                <span class="icz-radar-pulse"><x-filament::icon icon="heroicon-o-signal" style="width:1.3rem;height:1.3rem;color:var(--primary-300)"/></span>
                <div>
                    <p class="icz-radar-title">{{ $this->greeting() }}, {{ str(auth()->user()?->name)->before(' ') }}. Esto es lo que ve el Radar</p>
                    <p class="icz-radar-sub">Revisa pedidos, catálogo, visitas y vendedores por ti · {{ $this->periodLabel() }}</p>
                </div>
            </div>
        </div>

        @if ($insights === [])
            <p class="icz-radar-empty"><x-filament::icon icon="heroicon-o-check-circle" style="width:1.3rem;height:1.3rem;color:var(--success-400)"/> Todo en orden: nada urgente por ahora.</p>
        @else
            <div class="icz-radar-grid">
                @foreach ($insights as $insight)
                    <div class="icz-insight icz-tone-{{ $insight['tone'] }}">
                        <span class="icz-insight-icon"><x-filament::icon :icon="$insight['icon']"/></span>
                        <div style="min-width:0">
                            <p class="icz-insight-title">{{ $insight['title'] }}</p>
                            <p class="icz-insight-body">{{ $insight['body'] }}</p>
                            @if ($insight['url'])
                                <a href="{{ $insight['url'] }}" wire:navigate class="icz-insight-cta">{{ $insight['cta'] }} →</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</x-filament-widgets::widget>
