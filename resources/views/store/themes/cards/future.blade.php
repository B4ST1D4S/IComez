{{-- Future Market (ADR-019): tarjeta tipo consola de vidrio con borde de neón animado. --}}
<article {{ $attributes->class(['st-tcard fx-card group', 'is-soldout' => ! $available]) }}>
    <a href="{{ $product->storeUrl() }}" wire:navigate class="fx-media" tabindex="-1">
        <x-store.supplier-mark :product="$product"/>
        <span class="fx-hud" aria-hidden="true"></span>
        <x-store.product-image :product="$product" class="fx-img"/>
        <span class="fx-scan" aria-hidden="true"></span>
        @if ($discount && $discount > 0)
            <span class="fx-tag">-{{ $discount }}%</span>
        @endif
        @if ($isNew)
            <span class="fx-new">NEW</span>
        @endif
    </a>
    <x-store.social-actions :product="$product"/>
    <div class="fx-body">
        <p class="fx-brand">{{ $product->brand?->name ?? 'IComez' }} <span>//</span> {{ $product->code }}</p>
        <h3 class="fx-name"><a href="{{ $product->storeUrl() }}" wire:navigate class="after:absolute after:inset-0">{{ $product->name }}</a></h3>
        <div class="fx-row">
            <div>
                @if ($compareAt)<p class="fx-before">{{ \App\Support\Money::format($compareAt) }}</p>@endif
                <p class="fx-price">@if ($hasRange)<small>desde </small>@endif{{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/></p>
            </div>
            <x-store.availability :available="$available" :immediate="$product->hasImmediateStock()" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact class="relative z-10"/>
        </div>
        @include('store.themes.cards._actions', ['buyClass' => 'fx-buy', 'plusClass' => 'fx-plus', 'optionClass' => 'fx-buy w-full'])
    </div>
</article>
