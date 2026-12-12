@props(['theme', 'categories'])
@use('App\Enums\StoreTheme')
@php
    $freeShipping = app(\App\Support\StorePromo::class)->freeShippingHeadline();
@endphp
{{--
    Bloques de presentación propios de algunos temas (ADR-019). Solo enlazan a páginas que ya
    existen (catálogo, categorías, orden); no agregan lógica. Con el tema Original no se pinta nada.
--}}
@if ($theme === StoreTheme::MegaMarket)
    {{-- Mega Market: menú de todas las categorías y accesos rápidos. --}}
    <div class="st-mega-bar">
        <div class="mx-auto flex max-w-7xl items-center gap-1 overflow-x-auto px-4 sm:px-6 lg:px-8 no-scrollbar">
            <div class="relative shrink-0" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                <button type="button" class="st-mega-trigger" @click="open = ! open" :aria-expanded="open">
                    <x-heroicon-m-bars-3 class="size-5"/> Todas las categorías <x-heroicon-m-chevron-down class="size-4"/>
                </button>
                <div x-cloak x-show="open" x-transition.origin.top.left class="st-mega-menu">
                    @foreach ($categories as $category)
                        <a href="{{ route('store.category', $category->slug) }}" wire:navigate class="st-mega-item" @click="open = false">
                            <x-dynamic-component :component="\App\Support\CategoryIcon::for($category->name)" class="size-5"/>
                            <span>{{ $category->name }}</span>
                        </a>
                    @endforeach
                    <a href="{{ route('store.catalog') }}" wire:navigate class="st-mega-item st-mega-all" @click="open = false">
                        <x-heroicon-o-squares-2x2 class="size-5"/><span>Ver toda la tienda</span>
                    </a>
                </div>
            </div>
            <a href="{{ route('store.catalog', ['orden' => 'nuevos']) }}" wire:navigate class="st-mega-link"><x-heroicon-o-sparkles class="size-4"/> Recién llegados</a>
            <a href="{{ route('store.catalog', ['orden' => 'menor-precio']) }}" wire:navigate class="st-mega-link"><x-heroicon-o-tag class="size-4"/> Mejores precios</a>
            <a href="{{ route('store.catalog') }}" wire:navigate class="st-mega-link"><x-heroicon-o-fire class="size-4"/> Destacados</a>
            <span class="st-mega-note"><x-heroicon-o-truck class="size-4"/> {{ $freeShipping ?? 'Entrega en Cali y alrededores' }} · 1 a 3 días hábiles · pagas al confirmar</span>
        </div>
    </div>
@elseif ($theme === StoreTheme::BlackFriday)
    {{-- Black Friday: franja de ofertas. El % y la fecha son reales (StoreDeals). --}}
    @php
        $deals = app(\App\Support\StoreDeals::class);
        $upTo = $deals->maxDiscountPercent();
        $endsAt = $deals->endsAt();
    @endphp
    <div class="bf-bar">
        <div class="bf-bar-track">
            @foreach (range(1, 3) as $loopIndex)
                <span><b>Black Friday</b></span><span class="bf-bar-sep" aria-hidden="true"></span>
                @if ($upTo)<span>Hasta -{{ $upTo }}% en productos seleccionados</span><span class="bf-bar-sep" aria-hidden="true"></span>@endif
                @if ($endsAt)<span>Termina el {{ $endsAt->timezone('America/Bogota')->translatedFormat('j \d\e F') }}</span><span class="bf-bar-sep" aria-hidden="true"></span>@endif
                <span>Pagas cuando confirmamos</span><span class="bf-bar-sep" aria-hidden="true"></span>
                @if ($freeShipping)<span><b>{{ $freeShipping }}</b></span><span class="bf-bar-sep" aria-hidden="true"></span>@endif
                <span>Entrega en Cali, Candelaria, Palmira y alrededores en 1 a 3 días hábiles</span><span class="bf-bar-sep" aria-hidden="true"></span>
            @endforeach
        </div>
    </div>
@elseif ($theme === StoreTheme::NeoCommerce)
    {{-- Neo Commerce: franja animada con los beneficios. --}}
    <div class="st-neo-ticker" aria-hidden="true">
        <div class="st-neo-ticker-track">
            @foreach (range(1, 2) as $loopIndex)
                @if ($freeShipping)<span>{{ $freeShipping }}</span><span>✦</span>@endif
                <span>Entrega en 1 a 3 días hábiles</span><span>✦</span>
                <span>Pagas cuando confirmamos</span><span>✦</span>
                <span>Transferencia, Nequi o contra entrega</span><span>✦</span>
                <span>Novedades cada semana</span><span>✦</span>
            @endforeach
        </div>
    </div>
@endif
