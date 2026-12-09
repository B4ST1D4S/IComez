@props(['categories', 'activeCategory' => null])
@php
    /*
     * Vitrina Social (ADR-019): única fila de categorías del estilo (reemplaza la fila de texto).
     * Diseño propio de IComez: «cápsulas» cuadradas redondeadas, cada categoría con su propio
     * tono; la activa se rellena. «Descubre» va primero si está encendido.
     */
    $feedOn = app(\App\Support\SocialSettings::class)->feedEnabled();
    $onCatalog = request()->routeIs('store.catalog');
@endphp
<nav class="sc-caps-wrap" aria-label="Categorías">
    <div class="sc-caps no-scrollbar">
        @if ($feedOn)
            <a href="{{ route('store.discover') }}" wire:navigate class="sc-cap sc-cap-live">
                <span class="sc-cap-tile"><x-heroicon-s-play class="size-6"/><i class="sc-cap-eq" aria-hidden="true"><b></b><b></b><b></b></i></span>
                <span class="sc-cap-label">Descubre</span>
            </a>
        @endif
        <a href="{{ route('store.catalog') }}" wire:navigate @class(['sc-cap sc-tone-all', 'is-on' => $onCatalog]) @if ($onCatalog) aria-current="page" @endif>
            <span class="sc-cap-tile"><x-heroicon-o-squares-2x2 class="size-6"/></span>
            <span class="sc-cap-label">Todo</span>
        </a>
        @foreach ($categories as $category)
            @php($isActive = $activeCategory === $category->slug)
            <a href="{{ route('store.category', $category->slug) }}" wire:navigate @class(['sc-cap', 'sc-tone-'.($loop->index % 8), 'is-on' => $isActive]) @if ($isActive) aria-current="page" @endif title="{{ $category->name }}">
                <span class="sc-cap-tile"><x-dynamic-component :component="\App\Support\CategoryIcon::for($category->name)" class="size-6"/></span>
                <span class="sc-cap-label">{{ $category->name }}</span>
            </a>
        @endforeach
    </div>
</nav>
