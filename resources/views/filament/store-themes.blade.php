@use('App\Enums\StoreTheme')
@use('App\Models\StoreThemeVersion')
@php
    /** @var list<StoreTheme> $themes */
    $previewUrl = route('store.theme-preview', ['theme' => '__THEME__']);
    $stopUrl = route('store.theme-preview.stop');
    $when = fn ($date) => $date?->timezone('America/Bogota')->format('d/m/Y g:i a');
@endphp
{{-- Temas visuales de la tienda (ADR-019): tarjetas, borrador, vista previa e historial. --}}
<div x-data="{
        open: false, theme: null, label: '', page: 'inicio', device: 'desktop', scale: 1, stopping: null, nonce: 0,
        {{-- Antes de abrir otra vista previa se espera a que termine la anterior: así nunca se mezcla con el tema publicado. --}}
        async show(theme, label) {
            await this.stopping;
            this.theme = theme; this.label = label; this.page = 'inicio'; this.open = true;
            this.$nextTick(() => { this.fit(); this.load() });
        },
        go(page) { this.page = page; this.load() },
        setDevice(device) { this.device = device; this.$nextTick(() => this.fit()) },
        {{-- Cada carga pasa por la ruta de vista previa (que fija el tema en la sesión) con un número nuevo para no usar caché. --}}
        load() { this.nonce++; const frame = document.getElementById('icz-preview-frame'); if (frame) { frame.src = @js($previewUrl).replace('__THEME__', this.theme) + '?pagina=' + this.page + '&v=' + this.nonce } },
        fit() { const box = document.getElementById('icz-preview-stage'); if (box) { this.scale = this.device === 'desktop' ? Math.min(1, (box.clientWidth - 16) / 1280) : 1 } },
        close() { this.open = false; const frame = document.getElementById('icz-preview-frame'); if (frame) { frame.src = 'about:blank' } this.stopping = fetch(@js($stopUrl), { credentials: 'same-origin' }).catch(() => null) },
     }"
     x-on:resize.window.debounce.150ms="fit()"
     x-on:keydown.escape.window="open && close()"
     class="icz-themes">
    <style>
        .icz-themes { display: flex; flex-direction: column; gap: 1rem; margin-bottom: 1.5rem; }
        .icz-themes-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .5rem 1rem; }
        .icz-themes-head h2 { font-family: 'Sora', 'Inter', sans-serif; font-size: 1.15rem; font-weight: 700; }
        .icz-themes-head p { font-size: .85rem; color: var(--gray-500); }
        .icz-chip { display: inline-flex; align-items: center; gap: .35rem; border-radius: 999px; padding: .2rem .65rem; font-size: .72rem; font-weight: 600; }
        .icz-chip-ok { background: color-mix(in oklab, var(--success-500) 16%, transparent); color: var(--success-700); }
        .dark .icz-chip-ok { color: var(--success-300); }
        .icz-chip-draft { background: color-mix(in oklab, var(--warning-500) 18%, transparent); color: var(--warning-700); }
        .dark .icz-chip-draft { color: var(--warning-300); }
        .icz-chip-muted { background: color-mix(in oklab, var(--gray-400) 15%, transparent); color: var(--gray-600); }
        .dark .icz-chip-muted { color: var(--gray-300); }
        .icz-draft { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; padding: .75rem 1rem; border-radius: .9rem;
            background: color-mix(in oklab, var(--warning-500) 10%, transparent); border: 1px solid color-mix(in oklab, var(--warning-500) 35%, transparent); font-size: .875rem; }
        .icz-draft-actions { margin-left: auto; display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .icz-theme-grid { display: grid; gap: .9rem; grid-template-columns: repeat(auto-fill, minmax(16.5rem, 1fr)); }
        .icz-theme { display: flex; flex-direction: column; border-radius: 1rem; overflow: hidden; background: color-mix(in oklab, var(--gray-50) 70%, white);
            border: 1px solid color-mix(in oklab, var(--gray-400) 22%, transparent); }
        .dark .icz-theme { background: color-mix(in oklab, var(--gray-900) 80%, transparent); }
        .icz-theme.is-live { border-color: var(--success-500); box-shadow: 0 0 0 2px color-mix(in oklab, var(--success-500) 30%, transparent); }
        .icz-theme.is-draft { border-color: var(--warning-500); }
        .icz-theme-body { display: flex; flex: 1; flex-direction: column; gap: .45rem; padding: .85rem .95rem 1rem; }
        .icz-theme-title { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .icz-theme-title strong { font-size: .98rem; }
        .icz-theme-title small { color: var(--gray-500); font-weight: 600; margin-right: .35rem; }
        .icz-theme-desc { font-size: .8rem; color: var(--gray-600); line-height: 1.35; }
        .dark .icz-theme-desc { color: var(--gray-300); }
        .icz-theme-tags { display: flex; flex-wrap: wrap; gap: .3rem; }
        .icz-theme-tags span { font-size: .68rem; padding: .1rem .5rem; border-radius: 999px; background: color-mix(in oklab, var(--gray-400) 14%, transparent); }
        .icz-theme-meta { font-size: .7rem; color: var(--gray-500); }
        .icz-theme-actions { margin-top: auto; padding-top: .4rem; display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
        .icz-btn-preview { display: inline-flex; align-items: center; gap: .3rem; font-size: .78rem; font-weight: 600; padding: .38rem .7rem; border-radius: .5rem;
            background: color-mix(in oklab, var(--primary-500) 14%, transparent); color: var(--primary-700); }
        .dark .icz-btn-preview { color: var(--primary-300); }
        .icz-btn-preview svg { width: 1rem; height: 1rem; }

        /* Miniaturas: una «foto» de cada tema dibujada con CSS (no pesa ni depende de imágenes). */
        .icz-thumb { position: relative; height: 7.5rem; overflow: hidden; background: #f6f4ef; display: flex; flex-direction: column; gap: 6px; padding: 8px; }
        .icz-thumb i { display: block; border-radius: 4px; }
        .icz-thumb .t-head { height: 10px; background: #fff; border-radius: 999px; }
        .icz-thumb .t-hero { flex: 1; background: #fff; border-radius: 10px; position: relative; }
        .icz-thumb .t-hero::after { content: ''; position: absolute; left: 10px; top: 12px; width: 45%; height: 8px; border-radius: 4px; background: #1d2433; box-shadow: 0 14px 0 -1px #c9c3b7; }
        .icz-thumb .t-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 5px; height: 26px; }
        .icz-thumb .t-row i { background: #fff; border-radius: 6px; }
        .icz-thumb-future { background: linear-gradient(135deg, #0d1022, #1b1446 60%, #0b3a4a); }
        .icz-thumb-future .t-head { background: rgba(255,255,255,.12); box-shadow: 0 1px 0 #7c6cff; }
        .icz-thumb-future .t-hero { background: radial-gradient(circle at 75% 40%, rgba(106,95,245,.6), transparent 60%), rgba(255,255,255,.06); border: 1px solid rgba(124,108,255,.5); }
        .icz-thumb-future .t-hero::after { background: linear-gradient(90deg, #fff, #7ee8f7); box-shadow: 0 14px 0 -1px rgba(255,255,255,.25); }
        .icz-thumb-future .t-row i { background: rgba(255,255,255,.08); border: 1px solid rgba(126,232,247,.4); }
        .icz-thumb-premium { background: #fbfaf7; padding: 10px 14px; }
        .icz-thumb-premium .t-head { background: transparent; border-bottom: 1px solid #ddd; border-radius: 0; height: 9px; }
        .icz-thumb-premium .t-hero { background: #ece8e1; border-radius: 3px; }
        .icz-thumb-premium .t-hero::after { left: 50%; transform: translateX(-50%); width: 55%; height: 7px; background: #222; box-shadow: none; top: 45%; }
        .icz-thumb-premium .t-row { grid-template-columns: repeat(3, 1fr); gap: 10px; }
        .icz-thumb-premium .t-row i { background: #ece8e1; border-radius: 3px; }
        .icz-thumb-mega { background: #f1f2f5; gap: 4px; }
        .icz-thumb-mega .t-head { background: #fff; border: 2px solid #6a5ff5; border-radius: 4px; height: 12px; }
        .icz-thumb-mega .t-hero { flex: 0 0 22px; background: #161c30; border-radius: 3px; }
        .icz-thumb-mega .t-hero::after { display: none; }
        .icz-thumb-mega .t-row { grid-template-columns: repeat(6, 1fr); gap: 3px; height: auto; flex: 1; }
        .icz-thumb-mega .t-row i { border-radius: 3px; }
        .icz-thumb-neo { background: #f6f4ef; }
        .icz-thumb-neo .t-head { background: #111; height: 6px; border-radius: 0; margin: -8px -8px 0; }
        .icz-thumb-neo .t-hero { background: linear-gradient(135deg, #6a5ff5, #8b5cf6 55%, #3dd6ee); border-radius: 12px; }
        .icz-thumb-neo .t-hero::after { width: 60%; height: 11px; background: #fff; box-shadow: 0 16px 0 -3px rgba(255,255,255,.6); }
        .icz-thumb-neo .t-row { grid-template-columns: 1.2fr 1.2fr 1.2fr .6fr; }
        .icz-thumb-neo .t-row i { border-radius: 10px; }

        .icz-thumb-blackfriday { background: linear-gradient(160deg, #1d0c3a, #07040d 65%); }
        .icz-thumb-blackfriday .t-head { background: #a6ff1f; border-radius: 0; height: 7px; margin: -8px -8px 0; }
        .icz-thumb-blackfriday .t-hero { background: radial-gradient(circle at 85% 15%, rgb(123 44 255 / 0.7), transparent 70%), #12081f; border: 1px solid rgb(176 107 255 / 0.35); border-radius: 6px; }
        .icz-thumb-blackfriday .t-hero::after { width: 58%; height: 13px; background: #fff; box-shadow: 0 18px 0 -2px #a6ff1f; }
        .icz-thumb-blackfriday .t-row i { background: #170c2b; border: 1px solid #a6ff1f; border-radius: 5px; position: relative; }
        .icz-thumb-blackfriday .t-row i::after { content: ''; position: absolute; top: -4px; right: -4px; width: 10px; height: 10px; border-radius: 2px; background: #a6ff1f; }
        .icz-thumb-future { background: radial-gradient(circle at 80% 0, #3b2bb0, #05060d 60%); }
        .icz-thumb-social { background: #08080b; flex-direction: row; gap: 5px; }
        .icz-thumb-confianza { background: #f2f2f7; }
        .icz-thumb-confianza .t-head { background: rgb(255 255 255 / .8); box-shadow: 0 1px 2px rgb(0 0 0 / .06); }
        .icz-thumb-confianza .t-hero { border-radius: 14px; background: linear-gradient(90deg, #fff 0 48%, transparent 48%), #f2f2f7; }
        .icz-thumb-confianza .t-hero::before { content: ''; position: absolute; right: 6px; top: 6px; bottom: 6px; width: 46%; border-radius: 10px; background: radial-gradient(circle at 25% 30%, #ff3b30 0 3px, transparent 4px), linear-gradient(#e9e9ef, #e9e9ef) 0 0 / 48% 46% no-repeat, linear-gradient(#e9e9ef, #e9e9ef) 100% 0 / 48% 46% no-repeat, linear-gradient(#e9e9ef, #e9e9ef) 0 100% / 48% 46% no-repeat, linear-gradient(#e9e9ef, #e9e9ef) 100% 100% / 48% 46% no-repeat, #fff; box-shadow: 0 4px 10px -4px rgb(0 0 0 / .2); }
        .icz-thumb-confianza .t-hero::after { width: 36%; box-shadow: 0 14px 0 -1px #25d366; }
        .icz-thumb-confianza .t-row i { border-radius: 8px; box-shadow: 0 1px 2px rgb(0 0 0 / .06); }
        .icz-thumb-social .t-head { display: none; }
        .icz-thumb-social .t-hero { flex: 0 0 34%; border-radius: 10px; background: linear-gradient(160deg, #ff2e63, #ff7a45 60%, #2ee6d6); }
        .icz-thumb-social .t-hero::after { top: auto; bottom: 10px; width: 70%; height: 5px; background: #fff; box-shadow: 0 -8px 0 -1px rgba(255,255,255,.6); }
        .icz-thumb-social .t-row { flex: 1; height: auto; grid-template-columns: repeat(2, 1fr); }
        .icz-thumb-social .t-row i { border-radius: 8px; background: #1a1a22; border: 1px solid #2a2a33; }
        .icz-thumb-navidad { background: radial-gradient(circle at 50% 30%, #6e1427, #1d050b 75%); }
        .icz-thumb-navidad .t-head { background: linear-gradient(90deg, #8f6420, #f6dc9a, #8f6420); border-radius: 0; height: 6px; margin: -8px -8px 0; }
        .icz-thumb-navidad .t-hero { background: radial-gradient(circle at 20% 30%, rgb(255 255 255 / .5) 0 1px, transparent 1.5px) 0 0 / 11px 13px, radial-gradient(circle at 70% 60%, rgb(255 255 255 / .4) 0 1px, transparent 1.5px) 0 0 / 17px 9px, rgb(255 255 255 / .05); border: 1px solid rgb(226 189 107 / .45); border-radius: 8px; }
        .icz-thumb-navidad .t-hero::after { left: 50%; transform: translateX(-50%); width: 52%; height: 10px; background: linear-gradient(90deg, #8f6420, #f6dc9a, #e2bd6b); box-shadow: none; top: 40%; border-radius: 99px; }
        .icz-thumb-navidad .t-row i { background: #260810; border: 1px solid rgb(226 189 107 / .5); border-radius: 6px; }
        .icz-history { border-radius: .9rem; border: 1px solid color-mix(in oklab, var(--gray-400) 22%, transparent); }
        .icz-history summary { cursor: pointer; padding: .7rem 1rem; font-size: .85rem; font-weight: 600; }
        .icz-history table { width: 100%; font-size: .8rem; border-collapse: collapse; }
        .icz-history th, .icz-history td { text-align: left; padding: .45rem 1rem; border-top: 1px solid color-mix(in oklab, var(--gray-400) 16%, transparent); vertical-align: top; }
        .icz-history th { font-size: .7rem; color: var(--gray-500); font-weight: 600; }

        .icz-preview { position: fixed; inset: 0; z-index: 60; display: flex; flex-direction: column; background: rgb(0 0 0 / .72); padding: .75rem; }
        .icz-preview-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .55rem .75rem; border-radius: .9rem; background: var(--gray-900, #111); color: #fff; }
        .icz-preview-bar strong { margin-right: auto; font-size: .9rem; }
        .icz-seg { display: inline-flex; border-radius: .6rem; background: rgb(255 255 255 / .1); padding: 2px; }
        .icz-seg button { font-size: .75rem; font-weight: 600; padding: .3rem .65rem; border-radius: .5rem; color: rgb(255 255 255 / .75); }
        .icz-seg button.is-on { background: #fff; color: #111; }
        .icz-preview-close { font-size: .78rem; font-weight: 700; padding: .35rem .75rem; border-radius: .55rem; background: rgb(255 255 255 / .15); }
        .icz-stage { position: relative; flex: 1; margin-top: .6rem; overflow: hidden; display: flex; justify-content: center; align-items: flex-start; }
        .icz-frame { background: #fff; border: 0; border-radius: .75rem; transform-origin: top center; box-shadow: 0 30px 80px -20px rgb(0 0 0 / .6); }
        .icz-frame.is-mobile { width: 390px; height: min(800px, 100%); border-radius: 1.75rem; border: 8px solid #111; }
    </style>

    <div class="icz-themes-head">
        <div>
            <h2>Estilo de la tienda</h2>
            <p>Cambia cómo se ve la tienda sin tocar productos, precios, pedidos ni pagos. Se combina con la paleta de colores y con el modo claro u oscuro.</p>
        </div>
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: .5rem">
        {{ $this->brandLogoAction }}
        {{ $this->paletteSettingsAction }}
        {{ $this->promoBarAction }}
        {{ $this->socialSettingsAction }}
        </div>
    </div>

    @if ($draft)
        <div class="icz-draft">
            <span class="icz-chip icz-chip-draft">Borrador</span>
            <span><strong>{{ $draft->theme->getLabel() }}</strong> · lo eligió {{ $draft->creator?->name ?? '—' }} el {{ $when($draft->created_at) }}. Aún no lo ven los clientes.</span>
            <div class="icz-draft-actions">
                @if ($canPreview)
                    <button type="button" class="icz-btn-preview" x-on:click="show(@js($draft->theme->value), @js($draft->theme->getLabel()))">
                        <x-filament::icon icon="heroicon-m-eye"/> Vista previa
                    </button>
                    <button type="button" class="icz-btn-preview" x-on:click="show(@js($published->value), @js($published->getLabel().' (publicado)'))">
                        <x-filament::icon icon="heroicon-m-arrows-right-left"/> Comparar con el publicado
                    </button>
                @endif
                {{ $this->publishDraftAction }}
                {{ $this->discardDraftAction }}
            </div>
        </div>
    @endif

    <div class="icz-theme-grid">
        @foreach ($themes as $theme)
            @php
                $isLive = $published === $theme;
                $isDraft = $draft?->theme === $theme;
                $last = $lastChanges[$theme->value] ?? null;
            @endphp
            <article @class(['icz-theme', 'is-live' => $isLive, 'is-draft' => $isDraft && ! $isLive]) wire:key="theme-{{ $theme->value }}">
                <div class="icz-thumb icz-thumb-{{ $theme->value }}" aria-hidden="true">
                    <i class="t-head"></i><i class="t-hero"></i><span class="t-row"><i></i><i></i><i></i><i></i>@if ($theme === StoreTheme::MegaMarket)<i></i><i></i>@endif</span>
                </div>
                <div class="icz-theme-body">
                    <div class="icz-theme-title">
                        <strong><small>{{ $theme->number() }}</small>{{ $theme->getLabel() }}</strong>
                        @if ($isLive)
                            <span class="icz-chip icz-chip-ok">● Publicado</span>
                        @elseif ($isDraft)
                            <span class="icz-chip icz-chip-draft">Borrador</span>
                        @else
                            <span class="icz-chip icz-chip-muted">Inactivo</span>
                        @endif
                    </div>
                    <p class="icz-theme-desc">{{ $theme->getDescription() }} <em>{{ $theme->bestFor() }}</em></p>
                    <div class="icz-theme-tags">
                        @foreach ($theme->highlights() as $highlight)<span>{{ $highlight }}</span>@endforeach
                    </div>
                    <p class="icz-theme-meta">
                        @if ($last)
                            {{ $last->statusLabel() }} · {{ ($last->publisher ?? $last->creator)?->name ?? '—' }} · {{ $when($last->published_at ?? $last->updated_at) }}
                        @else
                            Sin cambios todavía
                        @endif
                    </p>
                    <div class="icz-theme-actions">
                        @if ($canPreview)
                            <button type="button" class="icz-btn-preview" x-on:click="show(@js($theme->value), @js($theme->getLabel()))">
                                <x-filament::icon icon="heroicon-m-eye"/> Vista previa
                            </button>
                        @endif
                        @if ($theme === StoreTheme::Christmas)
                            {{ $this->christmasColorsAction }}
                        @endif
                        @unless ($isLive)
                            @unless ($isDraft)
                                {{ ($this->saveThemeDraftAction)(['theme' => $theme->value]) }}
                            @endunless
                            @if ($theme === StoreTheme::Original)
                                {{ $this->restoreOriginalAction }}
                            @else
                                {{ ($this->publishThemeAction)(['theme' => $theme->value]) }}
                            @endif
                        @endunless
                    </div>
                </div>
            </article>
        @endforeach
    </div>

    @if ($history->isNotEmpty())
        <details class="icz-history">
            <summary>Historial de cambios ({{ $history->count() }})</summary>
            <div style="overflow-x: auto">
                <table>
                    <thead><tr><th>Fecha</th><th>Tema</th><th>Estado</th><th>Quién</th><th>Nota</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($history as $version)
                            <tr wire:key="theme-version-{{ $version->id }}">
                                <td>{{ $when($version->published_at ?? $version->created_at) }}</td>
                                <td>{{ $version->theme->getLabel() }}</td>
                                <td>{{ $version->statusLabel() }}</td>
                                <td>{{ ($version->publisher ?? $version->creator)?->name ?? '—' }}</td>
                                <td>{{ $version->note ?? '—' }}</td>
                                <td>
                                    @if ($version->status === StoreThemeVersion::SUPERSEDED)
                                        {{ ($this->restoreVersionAction)(['version' => $version->id]) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    {{-- Vista previa: la tienda real dentro de un marco, solo para quien la abre. No publica nada. --}}
    <div wire:ignore>
    <template x-teleport="body">
        <div x-cloak x-show="open" x-transition.opacity class="icz-preview" role="dialog" aria-modal="true" aria-label="Vista previa del tema">
            <div class="icz-preview-bar">
                <strong>Vista previa · <span x-text="label"></span></strong>
                <div class="icz-seg" role="group" aria-label="Página">
                    <button type="button" :class="page === 'inicio' && 'is-on'" @click="go('inicio')">Inicio</button>
                    <button type="button" :class="page === 'catalogo' && 'is-on'" @click="go('catalogo')">Catálogo</button>
                    <button type="button" :class="page === 'producto' && 'is-on'" @click="go('producto')">Producto</button>
                </div>
                <div class="icz-seg" role="group" aria-label="Dispositivo">
                    <button type="button" :class="device === 'desktop' && 'is-on'" @click="setDevice('desktop')">PC</button>
                    <button type="button" :class="device === 'mobile' && 'is-on'" @click="setDevice('mobile')">Celular</button>
                </div>
                <button type="button" class="icz-preview-close" @click="close()">Cerrar</button>
            </div>
            <p style="color: rgb(255 255 255 / .7); font-size: .72rem; margin: .4rem .25rem 0">Puedes navegar y abrir «Tu pedido» dentro de la vista previa. Los clientes siguen viendo el tema publicado.</p>
            <div class="icz-stage" id="icz-preview-stage">
                <iframe id="icz-preview-frame" src="about:blank" title="Vista previa de la tienda"
                        :class="device === 'mobile' ? 'icz-frame is-mobile' : 'icz-frame'"
                        :style="device === 'desktop' ? `width: 1280px; height: ${Math.round((document.getElementById('icz-preview-stage')?.clientHeight ?? 700) / scale)}px; transform: scale(${scale})` : ''"></iframe>
            </div>
        </div>
    </template>
    </div>
</div>
