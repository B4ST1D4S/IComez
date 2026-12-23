@php
    /*
     * Vitrina Confianza (D-51): limpia, clara y con aire de iPhone. Pensada para una tienda
     * nueva: de entrada muestra lo que se vende (ofertas, tendencia y nuevo) sin tener que
     * entrar al catálogo, da un buscador grande y quita el miedo a comprar con sellos de
     * compra segura y WhatsApp a la mano. Todo con datos reales: el descuento sale del
     * «precio antes», la tendencia de los pedidos y la empresa de la configuración.
     */
    $deals = app(\App\Support\StoreDeals::class);
    $storefront = app(\App\Support\Storefront::class);
    $organization = $storefront->organization();

    // Se piden más de 4 para que lo agotado quede al final y solo complete si faltan (D-64).
    $offers = $storefront->availableFirst($deals->topDeals(12), 4);
    $trending = $storefront->availableFirst(app(\App\Support\StoreSections::class)->products(
        new \App\Models\StoreSection(['type' => \App\Enums\StoreSectionType::Trending, 'item_limit' => 12]),
        $offers->modelKeys(),
    ), 4);
    $newest = $storefront->availableFirst($storefront->productQuery()
        ->whereNotIn('products.id', [...$offers->modelKeys(), ...$trending->modelKeys()])
        ->latest('published_at')->limit(12)->get(), 4);

    $tabs = collect([
        'ofertas' => ['label' => 'Ofertas', 'icon' => 'heroicon-s-tag', 'items' => $offers, 'url' => route('store.catalog')],
        'tendencia' => ['label' => 'Tendencia', 'icon' => 'heroicon-s-fire', 'items' => $trending, 'url' => route('store.catalog')],
        'nuevo' => ['label' => 'Nuevo', 'icon' => 'heroicon-s-sparkles', 'items' => $newest, 'url' => route('store.catalog', ['orden' => 'nuevos'])],
    ])->filter(fn (array $tab) => $tab['items']->isNotEmpty());

    $maxDiscount = $deals->maxDiscountPercent();
    $endsAt = $deals->endsAt();
    $quickCategories = $storefront->navigationCategories()->take(6);
    $payments = collect(app(\App\Support\PaymentOptions::class)->activeMethods($organization))
        ->map(fn (\App\Enums\PaymentMethod $method) => $method->getLabel())->values();
    $city = $organization?->city ?: 'Cali';
@endphp
<section class="cf-hero">
    <div class="cf-hero-grid">
        <div class="cf-intro">
            <p class="cf-chip"><span class="cf-dot"></span>{{ $section->displayEyebrow() ?? 'Directo del importador' }}</p>
            <h1 class="cf-title">{{ $section->displayTitle() }}</h1>
            @if ($section->subtitle)
                <p class="cf-text">{{ $section->subtitle }}</p>
            @endif

            {{-- Buscador grande en computador (en celular ya está arriba, en el encabezado). --}}
            <form action="{{ route('store.catalog') }}" method="get" class="cf-search" role="search">
                <x-heroicon-o-magnifying-glass class="cf-search-icon"/>
                <input type="search" name="q" placeholder="¿Qué estás buscando hoy?" aria-label="Buscar productos" enterkeyhint="search">
                <button type="submit">Buscar</button>
            </form>

            @if ($quickCategories->isNotEmpty())
                <nav class="cf-quick" aria-label="Accesos rápidos">
                    @foreach ($quickCategories as $category)
                        <a href="{{ route('store.category', $category->slug) }}" wire:navigate>
                            <x-dynamic-component :component="\App\Support\CategoryIcon::for($category->name)" class="size-4"/>{{ $category->name }}
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>

        @if ($tabs->isNotEmpty())
            {{-- Vitrina tipo iPhone: control segmentado para pasar entre ofertas, tendencia y nuevo. --}}
            <div class="cf-showcase" x-data="{ tab: @js($tabs->keys()->first()) }">
                <div class="cf-showcase-head">
                    <div class="cf-segmented" role="tablist">
                        @foreach ($tabs as $key => $tab)
                            <button type="button" role="tab" x-on:click="tab = @js($key)" x-bind:aria-selected="(tab === @js($key)).toString()" x-bind:class="tab === @js($key) && 'is-on'">
                                <x-dynamic-component :component="$tab['icon']" class="size-4"/>{{ $tab['label'] }}
                            </button>
                        @endforeach
                    </div>
                    @if ($maxDiscount && $tabs->has('ofertas'))
                        <span class="cf-upto" x-show="tab === 'ofertas'">Hasta <b>-{{ $maxDiscount }}%</b></span>
                    @endif
                </div>

                @if ($endsAt && $tabs->has('ofertas'))
                    <p class="cf-ends" x-show="tab === 'ofertas'" x-data="{
                            end: {{ $endsAt->getTimestamp() * 1000 }}, left: '',
                            tick() { const ms = Math.max(0, this.end - Date.now()); const d = Math.floor(ms / 864e5), h = Math.floor(ms / 36e5 % 24), m = Math.floor(ms / 6e4 % 60);
                                this.left = (d > 0 ? d + ' d ' : '') + h + ' h ' + String(m).padStart(2, '0') + ' min' },
                         }" x-init="tick(); setInterval(() => tick(), 30000)">
                        <x-heroicon-m-clock class="size-4"/> Las ofertas terminan en <b x-text="left"></b>
                    </p>
                @endif

                @foreach ($tabs as $key => $tab)
                    <div class="cf-tiles" role="tabpanel" x-show="tab === @js($key)" @if (! $loop->first) x-cloak @endif>
                        @foreach ($tab['items'] as $product)
                            @php
                                $off = $deals->discountOf($product);
                                $before = $product->storeCompareAtPrice();
                                $soldOut = ! $product->isAvailableInStore();
                            @endphp
                            <a href="{{ $product->storeUrl() }}" wire:navigate @class(['cf-tile', 'is-soldout' => $soldOut])>
                                <span class="cf-tile-img"><x-store.product-image :product="$product" :eager="$loop->parent->first && $loop->first"/></span>
                                @if ($off > 0 && ! $soldOut)<span class="cf-off">-{{ $off }}%</span>@endif
                                <span class="cf-tile-name">{{ $product->name }}</span>
                                <span class="cf-tile-price">
                                    <span>
                                        {{ \App\Support\Money::format($product->storePrice()) }}
                                        @if ($off > 0 && $before)<s>{{ \App\Support\Money::format($before) }}</s>@endif
                                    </span>
                                    @if ($soldOut)<span class="cf-soldout" data-sold-out>Agotado</span>@endif
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endforeach

                <a href="{{ route('store.catalog') }}" wire:navigate class="cf-showcase-all">Ver todos los productos <x-heroicon-m-chevron-right class="size-4"/></a>
            </div>
        @endif

        {{-- En celular van debajo de la vitrina: primero se ven los productos. --}}
        <div class="cf-ctas">
            <a href="{{ $buttonUrl }}" class="cf-cta" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>
                {{ $section->button_label ?: 'Ver la tienda' }} <x-heroicon-m-arrow-right class="size-5"/>
            </a>
            @if ($whatsapp)
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="cf-cta-wa">
                    <x-store.whatsapp-icon class="size-5"/> <span class="hidden sm:inline">Habla con un asesor</span><span class="sm:hidden">Asesoría</span>
                </a>
            @endif
        </div>
    </div>

    {{-- Compra segura: lo que quita el miedo a una tienda nueva. Solo promesas que IComez cumple. --}}
    <div class="cf-trust">
        <ul class="cf-trust-grid">
            <li>
                <span class="cf-trust-icon"><x-heroicon-o-shield-check class="size-6"/></span>
                <div><b>Pagas cuando confirmamos</b><small>Primero verificamos que tu producto está listo.</small></div>
            </li>
            <li>
                <span class="cf-trust-icon"><x-heroicon-o-truck class="size-6"/></span>
                <div><b>Llega en 1 a 3 días hábiles</b><small>Cali, Candelaria, Palmira y alrededores.</small></div>
            </li>
            <li>
                <span class="cf-trust-icon"><x-heroicon-o-banknotes class="size-6"/></span>
                <div><b>Paga como prefieras</b><small>{{ $payments->isNotEmpty() ? $payments->join(' · ') : 'Transferencia, Nequi o contra entrega' }}.</small></div>
            </li>
            <li>
                <span class="cf-trust-icon"><x-heroicon-o-building-storefront class="size-6"/></span>
                <div>
                    <b>Empresa de {{ $city }}</b>
                    <small>
                        @if (filled($organization?->tax_id))
                            {{ $organization->legal_name ?: $organization->name }} · NIT {{ $organization->tax_id }}
                        @else
                            Personas reales que te atienden por WhatsApp.
                        @endif
                    </small>
                </div>
            </li>
        </ul>
        <ol class="cf-steps" aria-label="Así compras">
            <li><span>1</span>Eliges tus productos</li>
            <li><span>2</span>Te confirmamos disponibilidad</li>
            <li><span>3</span>Eliges cómo pagar (contra entrega, transferencia u otro medio) y te lo entregamos lo antes posible</li>
        </ol>
    </div>
</section>
