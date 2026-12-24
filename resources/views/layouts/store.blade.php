@props(['title' => null, 'description' => null, 'canonical' => null, 'image' => null, 'noindex' => false])
@php
    $storefront = app(\App\Support\Storefront::class);
    $whatsapp = \App\Support\WhatsApp::link($storefront->whatsappNumber(), 'Hola IComez, quiero hacer una consulta.');
    $pageTitle = $title ? $title.' · IComez' : 'IComez — Tecnología y más, rápido y seguro en Cali';
    $pageDescription = $description ?? \App\Support\StorePromo::description();
    $promo = app(\App\Support\StorePromo::class);
    $freeShipping = $promo->freeShippingHeadline();
    $categories = $storefront->navigationCategories();
    $activeCategory = request()->routeIs('store.category') ? request()->route('slug') : null;
    $appearance = app(\App\Support\StoreAppearance::class);
    $viewer = auth()->user();
    // «Vende con nosotros» se invita a todos menos a quien ya es vendedor (tiene su portal).
    $inviteSellers = ! ($viewer?->hasRole('seller') ?? false);
    // La franja superior se puede ocultar desde Estilo de la tienda (D-51).
    $showPromoBar = $storefront->organization()?->show_promo_bar ?? true;
    // Tema visual (ADR-019): el Original no agrega atributo, así se ve exactamente como siempre.
    $storeTheme = \App\Support\ActiveStoreTheme::get();
    $previewTheme = $appearance->previewThemeFor($viewer);
    $social = app(\App\Support\SocialSettings::class);
    // Accesos a «Descubre» y «Guardados» solo donde el estilo tiene los botones (opcionales, ADR-020).
    $socialHere = $social->showsFor($storeTheme);
    // Quien tiene varios roles (p. ej. vendedor y mensajero) elige a cuál entrar (D-63).
    $accountPlaces = $viewer instanceof \App\Models\User ? \App\Http\Controllers\Store\AuthController::destinationsFor($viewer) : [];
@endphp
<!DOCTYPE html>
<html lang="es-CO" class="h-full" data-palette="{{ $appearance->paletteFor($viewer)->value }}" @if ($storeTheme !== \App\Enums\StoreTheme::Original) data-theme="{{ $storeTheme->value }}" @endif @if ($storeTheme->forcesDark()) data-force-dark @endif @if ($storeTheme === \App\Enums\StoreTheme::Christmas) data-xmas="{{ $appearance->christmasPalette()->value }}" @endif @if ($accountMode = $appearance->modeFor($viewer)) data-account-mode="{{ $accountMode }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $storeTheme->forcesDark() ? '#060914' : '#ffffff' }}" data-theme-color>
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    @if ($noindex)
        <meta name="robots" content="noindex, nofollow">
    @else
        <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    @endif
    <link rel="icon" href="{{ app(\App\Support\Brand::class)->faviconUrl() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="IComez">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:locale" content="es_CO">
    @if ($image)
        <meta property="og:image" content="{{ $image }}">
    @endif
    {{ $head ?? '' }}
    {{-- Tema claro/oscuro: preferencia guardada del cliente o, si no eligió, claro (D-55). Antes de pintar, sin parpadeo. --}}
    <script>
        (() => {
            {{-- Modo: el último elegido en este dispositivo, si no el de la cuenta, si no claro (ADR-015, D-55): la primera visita
                 se ve como se diseñó aunque el celular esté en modo oscuro; «Automático» sigue disponible en el selector. --}}
            const applyTheme = () => {
                const mode = localStorage.getItem('icomez-theme') ?? document.documentElement.dataset.accountMode ?? 'light';
                {{-- Algunos temas (Future Market, Black Friday) se diseñaron sobre negro: siempre oscuros (ADR-019). --}}
                const forced = document.documentElement.hasAttribute('data-force-dark');
                const dark = forced || (mode === 'system' ? window.matchMedia('(prefers-color-scheme: dark)').matches : mode === 'dark');
                document.documentElement.classList.toggle('dark', dark);
                document.querySelector('meta[data-theme-color]')?.setAttribute('content', dark ? '#060914' : '#ffffff');
            };
            window.icomezApplyTheme = applyTheme;
            applyTheme();
            {{-- Página anterior dentro de la tienda (por pestaña): el botón «Volver» regresa a la lista sin perder filtros ni posición. --}}
            const trackPage = () => {
                const current = sessionStorage.getItem('icomez-current');
                if (current !== location.href) {
                    sessionStorage.setItem('icomez-previous', current ?? '');
                    sessionStorage.setItem('icomez-current', location.href);
                }
            };
            trackPage();
            document.addEventListener('livewire:navigated', trackPage);
            window.icomezBack = (fallback) => {
                const previous = sessionStorage.getItem('icomez-previous');
                previous && previous.startsWith(location.origin) && history.length > 1 ? history.back() : Livewire.navigate(fallback);
            };
            {{-- Al navegar sin recargar (wire:navigate) Livewire reemplaza los atributos de <html>: se vuelve a aplicar antes de pintar. --}}
            document.addEventListener('livewire:navigating', (event) => event.detail.onSwap(applyTheme));
            document.addEventListener('livewire:navigated', applyTheme);
        })();
    </script>
    {{--
        Botones sociales (ADR-020): un solo pedido trae el estado de todos los productos visibles;
        al tocar, el cambio se ve al instante y se confirma con el servidor.
    --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.store('social', {
                states: {}, saved: null, pending: new Set(), timer: null, toast: '',
                empty: { like: false, save: false, likes: 0 },
                get(id) { return this.states[id] ?? this.empty },
                want(id) {
                    if (id in this.states) return;
                    this.pending.add(id); clearTimeout(this.timer); this.timer = setTimeout(() => this.load(), 80);
                },
                async load() {
                    const ids = [...this.pending]; this.pending.clear();
                    try {
                        const response = await fetch(@js(route('store.reactions.states')) + '?ids=' + ids.join(','), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (! response.ok) return;
                        const data = await response.json();
                        Object.entries(data.states).forEach(([id, state]) => this.states[id] = state);
                        this.saved = data.saved;
                    } catch (error) {}
                },
                async toggle(id, kind) {
                    const before = { ...this.get(id) };
                    const next = { ...before, [kind]: ! before[kind] };
                    if (kind === 'like') next.likes = Math.max(0, before.likes + (next.like ? 1 : -1));
                    this.states[id] = next;
                    if (kind === 'save' && this.saved !== null) this.saved += next.save ? 1 : -1;
                    if (kind === 'save') this.notify(next.save ? 'Guardado para después' : 'Quitado de guardados');
                    try {
                        const response = await fetch(@js(route('store.reactions.toggle', ['product' => '__ID__'])).replace('__ID__', id), {
                            method: 'POST', credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ kind }),
                        });
                        if (! response.ok) throw new Error();
                        const data = await response.json();
                        this.states[id] = { like: data.like, save: data.save, likes: data.likes };
                    } catch (error) {
                        this.states[id] = before;
                        this.notify('No pudimos guardar tu reacción. Intenta de nuevo.');
                    }
                },
                async share(url, title) {
                    if (navigator.share) { try { await navigator.share({ title, url }); } catch (error) {} return; }
                    try { await navigator.clipboard.writeText(url); this.notify('Enlace copiado'); } catch (error) { window.open('https://wa.me/?text=' + encodeURIComponent(title + ' ' + url), '_blank'); }
                },
                notify(message) { this.toast = message; clearTimeout(this.toastTimer); this.toastTimer = setTimeout(() => this.toast = '', 1800); },
            });
        });
    </script>
    @fonts
    @vite(['resources/css/app.css', 'resources/css/themes.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col">
    @if ($storeTheme === \App\Enums\StoreTheme::Christmas)
        <x-store.christmas-snow/>
    @endif
    <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2">Ir al contenido</a>

    {{-- En celular el encabezado se esconde al bajar y vuelve al subir: más pantalla para los productos. --}}
    <header class="st-header sticky top-0 z-40 border-b border-ink-200/70 bg-ink-50/80 backdrop-blur-xl transition-transform duration-300"
            x-data="{ hidden: false, lastY: 0 }"
            x-on:scroll.window.throttle.80ms="const y = window.scrollY; hidden = y > 160 && y > lastY && ! window.matchMedia('(min-width: 1024px)').matches; lastY = y"
            x-bind:class="hidden && '-translate-y-full'">
        {{-- Franja publicitaria (todos los estilos): domicilio gratis según las zonas y «Vende con nosotros». Se oculta desde el panel (D-51). --}}
        @if ($showPromoBar && ($freeShipping || $inviteSellers))
            <div class="st-promo-bar brand-gradient text-[12px] font-semibold sm:text-[13px]">
                <div class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-1.5 sm:px-6 lg:px-8">
                    {{-- Texto completo (sin cortar): en celular baja a dos líneas. --}}
                    <p class="flex min-w-0 items-start gap-1.5 leading-snug">
                        <x-heroicon-s-truck class="mt-px size-4 shrink-0"/>
                        <span>{{ $freeShipping ?? 'Entregamos en Cali y alrededores' }}<span class="font-normal opacity-90"> · llega en 1 a 3 días hábiles</span></span>
                    </p>
                    @if ($inviteSellers)
                        <a href="{{ route('store.seller-application') }}" class="st-sell-link group flex shrink-0 items-center gap-1 rounded-full bg-black/15 px-2.5 py-0.5 transition hover:bg-black/25">
                            <x-heroicon-s-sparkles class="size-3.5 animate-pulse"/>
                            <span>Vende con nosotros<span class="hidden sm:inline"> en IComez</span></span>
                            <x-heroicon-m-arrow-right class="size-3.5 transition group-hover:translate-x-0.5"/>
                        </a>
                    @endif
                </div>
            </div>
        @endif
        <div class="st-header-row mx-auto flex h-14 max-w-7xl items-center gap-2 px-4 sm:gap-3 sm:px-6 lg:h-16 lg:px-8">
            <a href="{{ route('store.home') }}" class="shrink-0" aria-label="IComez, inicio" wire:navigate><x-store.logo/></a>
            <livewire:store.delivery-picker />

            <form action="{{ route('store.catalog') }}" method="get" class="st-search relative ml-2 hidden max-w-xl flex-1 md:block" role="search">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-ink-400"/>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Busca celulares, audífonos, relojes…" aria-label="Buscar productos"
                       class="w-full rounded-full border border-ink-200 bg-ink-50 py-2.5 pr-4 pl-11 text-sm placeholder:text-ink-400 focus:border-volt-500 focus:bg-surface focus:ring-4 focus:ring-volt-500/15 focus:outline-none">
            </form>

            <nav class="ml-auto hidden items-center gap-1 text-sm font-medium text-ink-600 lg:flex">
                <a href="{{ route('store.catalog') }}" class="rounded-lg px-3 py-2 hover:bg-ink-50 hover:text-ink-900">Tienda</a>
                @if ($socialHere && $social->feedEnabled())
                    <a href="{{ route('store.discover') }}" wire:navigate class="flex items-center gap-1.5 rounded-lg px-3 py-2 hover:bg-ink-50 hover:text-ink-900"><x-heroicon-o-play-circle class="size-5"/> Descubre</a>
                @endif
                @if ($whatsapp)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="rounded-lg px-3 py-2 hover:bg-ink-50 hover:text-ink-900">Ayuda</a>
                @endif
                @if ($inviteSellers)
                    <a href="{{ route('store.seller-application') }}" class="st-sell-cta brand-gradient ml-1 flex items-center gap-1.5 rounded-full px-3.5 py-2 text-[13px] font-bold shadow-glow transition hover:scale-[1.03]">
                        <x-heroicon-s-sparkles class="size-4"/> Vende con nosotros
                    </a>
                @endif
            </nav>

            <div class="ml-auto flex items-center gap-1 lg:ml-0">
                @if ($socialHere && $social->feedEnabled())
                    <a href="{{ route('store.discover') }}" wire:navigate class="hidden size-10 place-items-center rounded-full text-ink-700 transition hover:bg-ink-100 sm:grid lg:hidden" aria-label="Descubre"><x-heroicon-o-play-circle class="size-6"/></a>
                @endif
                @if ($socialHere && $social->button('save'))
                    {{-- Guardados (ADR-020): con contador; funciona sin cuenta. --}}
                    <a href="{{ route('store.saved') }}" wire:navigate class="relative hidden size-10 place-items-center rounded-full text-ink-700 transition hover:bg-ink-100 sm:grid" aria-label="Mis guardados"
                       x-data x-init="$store.social?.saved === null && $store.social.want(0)">
                        <x-heroicon-o-bookmark class="size-6"/>
                        <span x-cloak x-show="$store.social?.saved > 0" x-text="$store.social?.saved" class="absolute -top-0.5 -right-0.5 grid min-w-5 place-items-center rounded-full bg-volt-600 px-1 text-[11px] leading-5 font-bold text-white"></span>
                    </a>
                @endif
                <x-store.theme-picker :palettes="$appearance->canChoose($viewer) ? $appearance->palettesFor($viewer) : []" :current="$appearance->paletteFor($viewer)" :signed-in="$viewer !== null" :offers-palettes="count($appearance->choosablePalettes()) > 1" :preview-all="$viewer?->can('storefront.manage') ?? false"/>
                @auth
                    @php($account = auth()->user())
                    @if (count($accountPlaces) > 1)
                        <div x-data="{ places: false }" @click.outside="places = false" @keydown.escape.window="places = false" class="relative hidden lg:block">
                            <button type="button" @click="places = ! places" :aria-expanded="places" data-account-places
                                    class="flex items-center gap-2 rounded-full py-1.5 pr-3 pl-1.5 text-sm font-medium text-ink-700 transition hover:bg-ink-100">
                                <span class="brand-gradient grid size-8 place-items-center rounded-full text-xs font-bold">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                                <span>{{ $accountPlaces[0]['label'] }}</span>
                                <x-heroicon-m-chevron-down class="size-4 text-ink-400"/>
                            </button>
                            <div x-cloak x-show="places" x-transition.origin.top.right class="absolute right-0 z-50 mt-2 w-60 overflow-hidden rounded-2xl border border-ink-100 bg-surface p-1.5 shadow-xl">
                                @foreach ($accountPlaces as $place)
                                    <a href="{{ $place['url'] }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink-800 transition hover:bg-ink-50">
                                        <x-dynamic-component :component="$place['icon']" class="size-5 text-volt-600"/>{{ $place['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <a href="{{ \App\Http\Controllers\Store\AuthController::homeFor($account) }}"
                           class="hidden items-center lg:flex gap-2 rounded-full py-1.5 pr-3 pl-1.5 text-sm font-medium text-ink-700 transition hover:bg-ink-100">
                            <span class="brand-gradient grid size-8 place-items-center rounded-full text-xs font-bold">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                            <span class="hidden sm:inline">{{ $account->isStaff() ? 'Panel' : ($account->portal() === 'customer' ? 'Mi cuenta' : 'Mi portal') }}</span>
                        </a>
                    @endif
                @else
                    <a href="{{ route('store.login') }}" class="hidden items-center gap-1.5 lg:flex rounded-full px-3 py-2 text-sm font-semibold text-ink-800 transition hover:bg-ink-100">
                        <x-heroicon-o-user-circle class="size-6"/><span class="hidden sm:inline">Ingresar</span>
                    </a>
                @endauth
                <livewire:store.cart />
            </div>
        </div>

        <form action="{{ route('store.catalog') }}" method="get" class="flex items-center gap-2 px-4 pb-2.5 md:hidden" role="search">
            <div class="relative flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-ink-400"/>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="¿Qué estás buscando?" aria-label="Buscar productos"
                       class="w-full rounded-full border border-ink-200 bg-ink-50 py-2.5 pr-4 pl-11 text-sm focus:border-volt-500 focus:bg-surface focus:outline-none">
            </div>
            {{-- En celular, «Descubre» y «Guardados» van junto al buscador para no apretar la fila de arriba (ADR-020). --}}
            @if ($socialHere && $social->feedEnabled())
                <a href="{{ route('store.discover') }}" wire:navigate class="grid size-10 shrink-0 place-items-center rounded-full border border-ink-200 text-ink-700 sm:hidden" aria-label="Descubre"><x-heroicon-o-play-circle class="size-5"/></a>
            @endif
            @if ($socialHere && $social->button('save'))
                <a href="{{ route('store.saved') }}" wire:navigate class="relative grid size-10 shrink-0 place-items-center rounded-full border border-ink-200 text-ink-700 sm:hidden" aria-label="Mis guardados">
                    <x-heroicon-o-bookmark class="size-5"/>
                    <span x-data x-cloak x-show="$store.social?.saved > 0" x-text="$store.social?.saved" class="absolute -top-1 -right-1 grid min-w-4 place-items-center rounded-full bg-volt-600 px-1 text-[10px] leading-4 font-bold text-white"></span>
                </a>
            @endif
        </form>

        <x-store.theme-extras :theme="$storeTheme" :categories="$categories"/>

        {{-- Vitrina Social usa su propia fila de categorías con íconos (debajo del encabezado). --}}
        @if ($categories->isNotEmpty() && $storeTheme !== \App\Enums\StoreTheme::SocialShowcase)
            <nav class="st-catnav lg:border-t lg:border-ink-100/80" aria-label="Categorías">
                <div class="no-scrollbar mx-auto flex max-w-7xl gap-1.5 overflow-x-auto px-4 pb-2.5 text-sm sm:px-6 lg:gap-1 lg:px-8 lg:py-1.5">
                    <a href="{{ route('store.catalog') }}" wire:navigate
                       @class([
                           'shrink-0 rounded-full px-3 py-1.5 font-medium transition max-lg:border',
                           'border-selected bg-selected text-on-selected' => request()->routeIs('store.catalog'),
                           'border-ink-200 text-ink-600 hover:bg-ink-100 hover:text-ink-900' => ! request()->routeIs('store.catalog'),
                       ])>Todo</a>
                    @foreach ($categories as $category)
                        <a href="{{ route('store.category', $category->slug) }}" wire:navigate
                           @class([
                               'shrink-0 rounded-full px-3 py-1.5 font-medium transition max-lg:border',
                               'border-selected bg-selected text-on-selected' => $activeCategory === $category->slug,
                               'border-ink-200 text-ink-600 hover:bg-ink-100 hover:text-ink-900' => $activeCategory !== $category->slug,
                           ])>{{ $category->name }}</a>
                    @endforeach
                </div>
            </nav>
        @endif

    </header>

    <main id="contenido" class="flex-1">
        @if ($storeTheme === \App\Enums\StoreTheme::SocialShowcase && $categories->isNotEmpty())
            @include('store.themes.social-categories', ['categories' => $categories, 'activeCategory' => $activeCategory])
        @endif
        {{ $slot }}
    </main>

    <footer class="st-footer mt-16 border-t border-ink-200/70 bg-ink-100/70 pb-[calc(9rem+env(safe-area-inset-bottom))] text-ink-600 lg:mt-24 lg:pb-0">
        <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-4 lg:px-8">
            <div class="md:col-span-2">
                <x-store.logo/>
                <p class="mt-4 max-w-sm text-sm leading-relaxed text-ink-500">{{ \App\Support\StorePromo::TAGLINE }} {{ \App\Support\StorePromo::DELIVERY }}</p>
                @if ($inviteSellers)
                    <a href="{{ route('store.seller-application') }}" class="st-sell-card brand-gradient mt-6 flex max-w-sm items-center gap-3 rounded-2xl p-4 shadow-glow transition hover:-translate-y-0.5">
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-black/15"><x-heroicon-s-megaphone class="size-6"/></span>
                        <span class="flex-1">
                            <span class="block font-display text-base font-bold">Vende con nosotros en IComez</span>
                            <span class="block text-xs font-medium opacity-90">Gana comisión compartiendo tu enlace. Sin inventario, sin inversión.</span>
                        </span>
                        <x-heroicon-m-arrow-right class="size-5 shrink-0"/>
                    </a>
                @endif
            </div>
            <div>
                <h2 class="text-xs font-semibold tracking-[0.2em] text-ink-900 uppercase">Compra segura</h2>
                <ul class="mt-4 space-y-2.5 text-sm">
                    <li class="flex gap-2"><x-heroicon-o-shield-check class="size-5 shrink-0 text-volt-600"/> Pagas cuando confirmamos tu pedido</li>
                    <li class="flex gap-2"><x-heroicon-o-truck class="size-5 shrink-0 text-volt-600"/> {{ \App\Support\StorePromo::DELIVERY }}</li>
                    @if ($freeShipping)
                        <li class="flex gap-2 font-semibold text-ink-900"><x-heroicon-o-gift class="size-5 shrink-0 text-volt-600"/> {{ $freeShipping }}</li>
                    @endif
                    <li class="flex gap-2"><x-heroicon-o-chat-bubble-left-right class="size-5 shrink-0 text-volt-600"/> Atención directa por WhatsApp</li>
                </ul>
            </div>
            <div>
                <h2 class="text-xs font-semibold tracking-[0.2em] text-ink-900 uppercase">IComez</h2>
                <ul class="mt-4 space-y-2.5 text-sm">
                    <li><a href="{{ route('store.catalog') }}" class="hover:text-ink-900">Tienda</a></li>
                    <li><a href="{{ route('store.seller-application') }}" class="font-semibold text-volt-700 hover:text-ink-900">Vende con nosotros ✦</a></li>
                    <li><a href="{{ route('store.register') }}" class="hover:text-ink-900">Crear cuenta</a></li>
                    <li><a href="{{ route('store.privacy') }}" class="hover:text-ink-900">Tratamiento de datos personales</a></li>
                    @if ($whatsapp)
                        <li><a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="hover:text-ink-900">Escríbenos por WhatsApp</a></li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="border-t border-ink-200/70">
            <p class="mx-auto max-w-7xl px-4 py-6 text-xs text-ink-500 sm:px-6 lg:px-8">© {{ now()->year }} IComez · Cali, Colombia · Precios en pesos colombianos con IVA incluido.</p>
        </div>
    </footer>

    {{-- Aviso corto de los botones sociales («Guardado», «Enlace copiado»). --}}
    <div x-data x-cloak x-show="$store.social?.toast" x-transition.opacity class="sa-toast" role="status" x-text="$store.social?.toast"></div>

    @if ($viewer === null && ($storefront->organization()?->welcome_invite_enabled ?? true) && ! request()->routeIs('store.login*', 'store.register*', 'store.checkout', 'store.tracking', 'store.privacy', 'store.seller-application*'))
        <x-store.welcome-invite :bonus-amount="$storefront->organization()?->welcome_bonus_amount ?: null" :hours="$storefront->organization()?->welcome_invite_hours ?? 6"/>
    @endif

    @if ($previewTheme)
        <x-store.theme-preview-bar :theme="$previewTheme"/>
    @endif
</body>
</html>
