{{-- Neo Commerce (ADR-019): foto a sangre con el nombre y el precio encima, estilo campaña. --}}
<article {{ $attributes->class(['st-tcard nc-card group', 'is-soldout' => ! $available]) }}>
    <a href="{{ $product->storeUrl() }}" wire:navigate class="nc-media" tabindex="-1">
        <x-store.product-image :product="$product" class="nc-img"/>
    </a>
    <x-store.supplier-mark :product="$product"/>
    <x-store.social-actions :product="$product"/>
    <div class="nc-badges">
        @if ($isNew)<span class="nc-badge">Nuevo</span>@endif
        @if ($discount && $discount > 0)<span class="nc-badge nc-badge-hot">-{{ $discount }}%</span>@endif
    </div>
    <div class="nc-overlay">
        <h3 class="nc-name"><a href="{{ $product->storeUrl() }}" wire:navigate class="after:absolute after:inset-0">{{ $product->name }}</a></h3>
        <p class="nc-price">
            @if ($hasRange)<small>desde </small>@endif{{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/>
            @if ($compareAt)<s>{{ \App\Support\Money::format($compareAt) }}</s>@endif
        </p>
        <x-store.sold-out-tag :available="$available" class="relative z-10 self-start"/>
        @if ($available && $product->hasImmediateStock())<x-store.availability :immediate="true" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact class="relative z-10 self-start"/>@endif
        @include('store.themes.cards._actions', ['buyClass' => 'nc-buy', 'plusClass' => 'nc-plus', 'optionClass' => 'nc-buy'])
    </div>
</article>
