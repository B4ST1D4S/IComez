@php
    $cards = \App\Filament\Resources\CatalogSourceItems\Pages\ListCatalogSourceItems::CARDS;
@endphp
{{-- Tarjetas del módulo de sincronización (ADR-016): conteo a la vista y filtro con un toque. --}}
<div>
    <style>
        .icz-cards { display: grid; gap: .6rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 768px) { .icz-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (min-width: 1280px) { .icz-cards { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
        .icz-card { position: relative; display: flex; flex-direction: column; gap: .15rem; text-align: left; border-radius: 1rem; padding: .8rem .9rem; cursor: pointer;
            background: color-mix(in oklab, var(--gray-50) 70%, white); border: 1px solid color-mix(in oklab, var(--gray-400) 22%, transparent); transition: transform .15s, box-shadow .15s, border-color .15s; }
        .dark .icz-card { background: color-mix(in oklab, var(--gray-900) 80%, transparent); }
        .icz-card:hover { transform: translateY(-1px); box-shadow: 0 10px 24px -14px rgb(0 0 0 / .25); }
        .icz-card-top { display: flex; align-items: center; justify-content: space-between; gap: .4rem; }
        .icz-card-icon { display: grid; place-items: center; width: 1.9rem; height: 1.9rem; border-radius: .6rem; }
        .icz-card-icon svg { width: 1.05rem; height: 1.05rem; }
        .icz-card-count { font-family: 'Sora', 'Inter', sans-serif; font-size: 1.6rem; font-weight: 700; letter-spacing: -.03em; line-height: 1.1; }
        .icz-card-label { font-size: .85rem; font-weight: 600; }
        .icz-card-hint { font-size: .72rem; line-height: 1.3; color: var(--gray-500); }
        .icz-card.is-active { border-color: var(--primary-500); box-shadow: 0 0 0 2px color-mix(in oklab, var(--primary-500) 35%, transparent); }
        .icz-card.is-empty .icz-card-count { color: var(--gray-400); }
        @foreach (['warning', 'danger', 'success', 'info', 'gray', 'primary'] as $tone)
            .icz-tone-{{ $tone }} .icz-card-icon { background: color-mix(in oklab, var(--{{ $tone }}-500) 15%, transparent); color: var(--{{ $tone }}-600); }
            .dark .icz-tone-{{ $tone }} .icz-card-icon { color: var(--{{ $tone }}-400); }
        @endforeach
    </style>

    <div class="icz-cards" role="tablist" aria-label="Filtros de la sincronización">
        @foreach ($cards as $key => $card)
            @php($count = $counts[$key] ?? 0)
            <button type="button" role="tab" wire:click="$set('activeTab', @js($key))" wire:loading.attr="aria-busy"
                    aria-selected="{{ $active === $key ? 'true' : 'false' }}"
                    @class(['icz-card', 'icz-tone-'.$card['tone'], 'is-active' => $active === $key, 'is-empty' => $count === 0 && $key !== 'all'])>
                <span class="icz-card-top">
                    <span class="icz-card-count">{{ number_format($count, 0, ',', '.') }}</span>
                    <span class="icz-card-icon"><x-filament::icon :icon="$card['icon']"/></span>
                </span>
                <span class="icz-card-label">{{ $card['label'] }}</span>
                <span class="icz-card-hint">{{ $card['hint'] }}</span>
            </button>
        @endforeach
    </div>
</div>
