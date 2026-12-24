{{-- Premium Store (ADR-019): ficha editorial, foto vertical y segunda foto al pasar el cursor. --}}
@php($second = $images->get(1))
<article {{ $attributes->class(['st-tcard pm-card group', 'is-soldout' => ! $available]) }}>
    <a href="{{ $product->storeUrl() }}" wire:navigate class="pm-media" tabindex="-1">
        <x-store.supplier-mark :product="$product"/>
        <x-store.product-image :product="$product" class="pm-img"/>
        @if ($second)
            <img src="{{ $second->thumbUrl() }}" alt="" loading="lazy" decoding="async" class="pm-img pm-img-alt">
        @endif
        @if ($discount && $discount > 0)<span class="pm-tag">−{{ $discount }}%</span>@endif
    </a>
    <x-store.social-actions :product="$product"/>
    <div class="pm-body">
        @if ($product->brand)<p class="pm-brand">{{ $product->brand->name }}</p>@endif
        <h3 class="pm-name"><a href="{{ $product->storeUrl() }}" wire:navigate class="after:absolute after:inset-0">{{ $product->name }}</a></h3>
        <p class="pm-price">
            @if ($compareAt)<s>{{ \App\Support\Money::format($compareAt) }}</s>@endif
            @if ($hasRange)desde @endif{{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/>
        </p>
        <x-store.sold-out-tag :available="$available" class="relative z-10 self-start"/>
        @if ($available && $product->hasImmediateStock())<x-store.availability :immediate="true" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact class="relative z-10 self-start"/>@endif
        @include('store.themes.cards._actions', ['buyClass' => 'pm-buy', 'plusClass' => 'pm-plus', 'optionClass' => 'pm-link', 'buyLabel' => 'Lo quiero', 'plusLabel' => 'Añadir', 'wrapClass' => 'pm-actions'])
    </div>
</article>
