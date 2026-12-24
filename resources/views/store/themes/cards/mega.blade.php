{{-- Mega Market (ADR-019): tarjeta de marketplace con «Antes», «Ahorras» y compra rápida. --}}
<article {{ $attributes->class(['st-tcard mg-card group', 'is-soldout' => ! $available]) }}>
    <a href="{{ $product->storeUrl() }}" wire:navigate class="mg-media" tabindex="-1">
        <x-store.supplier-mark :product="$product"/>
        <x-store.product-image :product="$product" class="mg-img"/>
        @if ($discount && $discount > 0)
            <span class="mg-ribbon">{{ $discount }}% OFF</span>
        @endif
    </a>
    <x-store.social-actions :product="$product"/>
    <div class="mg-body">
        <h3 class="mg-name"><a href="{{ $product->storeUrl() }}" wire:navigate class="after:absolute after:inset-0">{{ $product->name }}</a></h3>
        @if ($compareAt)
            <p class="mg-before">Antes: <s>{{ \App\Support\Money::format($compareAt) }}</s></p>
        @endif
        <p class="mg-price">@if ($hasRange)<small>desde </small>@endif{{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/></p>
        @if ($saving > 0)
            <p class="mg-saving">Ahorras {{ \App\Support\Money::format($saving) }}</p>
        @endif
        <p class="mg-ship"><x-heroicon-m-truck class="size-4"/> Envío a tu zona · pagas al confirmar</p>
        <x-store.availability :available="$available" :immediate="$product->hasImmediateStock()" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact class="relative z-10 self-start"/>
        @include('store.themes.cards._actions', ['buyClass' => 'mg-buy', 'plusClass' => 'mg-plus', 'optionClass' => 'mg-buy w-full justify-center', 'buyLabel' => 'Comprar ya', 'wrapClass' => 'mg-actions'])
    </div>
</article>
