@props(['product'])
@php
    $price = $product->storePrice();
    $compareAt = $product->storeCompareAtPrice();
    $available = $product->isAvailableInStore();
    $sellableVariants = $product->storeVariants()->filter(fn ($variant) => $variant->isSellable());
    $discount = $compareAt ? (int) round(100 - ($price * 100 / $compareAt)) : null;
    $images = $product->images->take(6)->values();
    // Tema visual (ADR-019): cada tema nuevo tiene su propia tarjeta con los mismos datos y botones.
    $cardTheme = \App\Support\ActiveStoreTheme::get();
    $themedCard = $cardTheme !== \App\Enums\StoreTheme::Original ? 'store.themes.cards.'.$cardTheme->value : null;
@endphp
@if ($themedCard && view()->exists($themedCard))
    @include($themedCard, ['saving' => $compareAt ? $compareAt - $price : 0, 'isNew' => $product->published_at?->gt(now()->subDays(14)) ?? false, 'hasRange' => $product->storeVariants()->pluck('price')->unique()->count() > 1])
@else
<article {{ $attributes->class('st-card group relative flex flex-col overflow-hidden rounded-card border border-ink-100 bg-surface transition duration-200 hover:-translate-y-0.5 hover:border-volt-200 hover:shadow-glow') }}
    @if ($images->count() > 1)
           x-data="{
               index: 0, total: {{ $images->count() }}, armed: false, timer: null,
               start() { if (this.timer) return; this.armed = true; this.timer = setInterval(() => this.index = (this.index + 1) % this.total, 1200) },
               stop() { clearInterval(this.timer); this.timer = null; this.index = 0 },
               touch: window.matchMedia('(hover: none)').matches,
           }"
           @mouseenter="start()" @mouseleave="stop()" @focusin="start()" @focusout="stop()"
           x-intersect:enter.threshold.60="touch && start()" x-intersect:leave="touch && stop()"
    @endif
>
    {{--
        Vista rápida: al pasar el cursor (o, en celular, cuando la tarjeta está en pantalla)
        las fotos rotan solas. Las fotos extra solo se descargan la primera vez que se activa,
        para que la página cargue rápido.
    --}}
    <a href="{{ $product->storeUrl() }}" wire:navigate class="st-card-media relative block aspect-square overflow-hidden bg-surface p-2 sm:p-4">
        <x-store.supplier-mark :product="$product"/>
        @if ($images->count() > 1)
            @foreach ($images as $position => $image)
                <img @if ($position === 0) src="{{ $image->thumbUrl() }}" @else x-bind:src="armed ? @js($image->thumbUrl()) : null" @endif
                     alt="{{ $position === 0 ? ($image->alt ?: $product->name) : '' }}" loading="lazy" decoding="async"
                     class="absolute inset-2 h-[calc(100%-1rem)] w-[calc(100%-1rem)] object-contain sm:inset-4 sm:h-[calc(100%-2rem)] sm:w-[calc(100%-2rem)] transition-opacity duration-500"
                     x-bind:class="index === {{ $position }} ? 'opacity-100' : 'opacity-0'">
            @endforeach
            <div class="absolute inset-x-0 bottom-2 flex justify-center gap-1 opacity-0 transition group-hover:opacity-100" x-bind:class="timer && 'opacity-100'" aria-hidden="true">
                @foreach ($images as $position => $image)
                    <span class="h-1 rounded-full transition-all duration-300" x-bind:class="index === {{ $position }} ? 'w-4 bg-volt-500' : 'w-1.5 bg-ink-300'"></span>
                @endforeach
            </div>
            <span class="absolute right-2 bottom-2 flex sm:right-3 sm:bottom-3 items-center gap-1 rounded-full bg-surface/90 px-2 py-0.5 text-[11px] font-medium text-ink-600 shadow-sm transition group-hover:opacity-0" x-bind:class="timer && 'opacity-0'">
                <x-heroicon-m-photo class="size-3.5"/>{{ $images->count() }}
            </span>
        @else
            <x-store.product-image :product="$product" class="transition duration-300 group-hover:scale-[1.03]"/>
        @endif
        @if ($discount && $discount > 0)
            <span class="absolute top-3 left-3 rounded-full bg-ink-900 px-2.5 py-1 text-xs font-semibold text-ink-50">-{{ $discount }}%</span>
        @endif
    </a>
    <x-store.social-actions :product="$product"/>
    <div class="st-card-body flex flex-1 flex-col gap-1.5 border-t border-ink-100/70 p-3 sm:gap-2 sm:p-4">
        @if ($product->brand)
            <p class="text-xs font-medium tracking-wide text-ink-400 uppercase">{{ $product->brand->name }}</p>
        @endif
        <h3 class="line-clamp-2 min-h-[2.5em] text-[13px] leading-snug font-medium text-ink-900 sm:text-sm">
            <a href="{{ $product->storeUrl() }}" wire:navigate class="after:absolute after:inset-0">{{ $product->name }}</a>
        </h3>
        <div class="mt-auto flex flex-wrap items-end justify-between gap-x-2 gap-y-1 pt-1">
            <div>
                @if ($compareAt)
                    <p class="text-xs text-ink-400 line-through">{{ \App\Support\Money::format($compareAt) }}</p>
                @endif
                <p class="st-price font-display text-base font-semibold tracking-tight text-ink-950 sm:text-lg">
                    @if ($product->storeVariants()->pluck('price')->unique()->count() > 1)<span class="text-xs font-normal text-ink-500">desde </span>@endif{{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/>
                </p>
            </div>
            <x-store.availability :available="$available" :immediate="$product->hasImmediateStock()" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact class="relative z-10"/>
        </div>
        @if ($available)
            @if ($sellableVariants->count() === 1)
                {{-- «Lo quiero» abre el pedido listo para confirmar; «+» lo suma a la barra sin interrumpir. --}}
                <div class="st-card-actions relative z-10 mt-1.5 flex gap-1.5 sm:mt-2 sm:gap-2">
                    <button type="button" x-data x-on:click="Livewire.dispatch('cart-add', { variantId: {{ $sellableVariants->first()->id }}, buy: true })"
                            class="btn-primary flex-1 gap-1.5 px-2 py-2.5 whitespace-nowrap max-sm:text-[13px]" aria-label="Lo quiero: pedir {{ $product->name }}">
                        <x-heroicon-m-bolt class="size-4"/> Lo quiero
                    </button>
                    <button type="button" x-data x-on:click="Livewire.dispatch('cart-add', { variantId: {{ $sellableVariants->first()->id }} })"
                            class="btn-ghost px-2.5 py-2.5 sm:px-3" aria-label="Sumar {{ $product->name }} al pedido" title="Sumar al pedido">
                        <x-heroicon-m-plus class="size-4"/>
                    </button>
                </div>
            @else
                <a href="{{ $product->storeUrl() }}" wire:navigate class="btn-ghost relative z-10 mt-2 w-full py-2.5">Elegir opción</a>
            @endif
        @endif
    </div>
</article>
@endif
