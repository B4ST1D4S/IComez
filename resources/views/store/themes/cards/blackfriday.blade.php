{{--
    Black Friday v2 «Neón» (ADR-019): tarjeta de vidrio violeta; las que tienen descuento real se
    resaltan con marco neón lima, cinta «Black Friday» y etiqueta pixelada del porcentaje.
    Solo muestra descuento si el producto tiene «precio antes» real; nunca lo inventa.

    Con varias fotos pasan solas con una transición «glitch» propia del estilo: la foto nueva entra
    por bloques de píxeles con destello lima y violeta y una línea de escáner; abajo, un contador
    pixelado. Solo mientras la tarjeta está en pantalla (fotos extra se descargan al empezar) y
    sin movimiento si el equipo pide «reducir animaciones». El tiempo por foto se ajusta en el panel.
--}}
@php
    $isDeal = $discount && $discount > 0;
    $slides = $images->take(5)->values();
    $multi = $slides->count() > 1;
    $slideMs = max(app(\App\Support\SocialSettings::class)->slideMs(), 2200);
@endphp
<article {{ $attributes->class(['st-tcard bf-card group', 'is-deal' => $isDeal, 'is-soldout' => ! $available]) }}
    @if ($multi)
        x-data="{
            i: 0, n: {{ $slides->count() }}, armed: false, timer: null,
            still: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            play() { if (this.timer || this.still) return; this.armed = true; this.timer = setInterval(() => this.advance(), {{ $slideMs }}) },
            advance() { const next = (this.i + 1) % this.n; const img = this.$root.querySelectorAll('.bf-slide')[next]; if (img && img.complete && img.naturalWidth > 0) { this.i = next } },
            stop() { clearInterval(this.timer); this.timer = null },
        }"
        x-intersect:enter.threshold.50="play()" x-intersect:leave="stop()"
    @endif
>
    <a href="{{ $product->storeUrl() }}" wire:navigate @class(['bf-media', 'bf-media-multi' => $multi]) tabindex="-1">
        <x-store.supplier-mark :product="$product"/>
        @if ($multi)
            @foreach ($slides as $position => $image)
                <img @if ($position === 0) src="{{ $image->thumbUrl() }}" @else x-bind:src="armed ? @js($image->thumbUrl()) : null" @endif
                     alt="{{ $position === 0 ? ($image->alt ?: $product->name) : '' }}" loading="lazy" decoding="async"
                     class="bf-img bf-slide" :class="i === {{ $position }} && 'is-on'" @if ($position === 0) data-first @endif>
            @endforeach
            <span class="bf-scan" :class="timer && (i % 2 ? 'is-a' : 'is-b')" aria-hidden="true"></span>
            <span class="bf-count" aria-hidden="true"><b x-text="String(i + 1).padStart(2, '0')">01</b>/{{ str_pad((string) $slides->count(), 2, '0', STR_PAD_LEFT) }}</span>
            <span class="bf-dots" aria-hidden="true">
                @foreach ($slides as $position => $image)<i :class="i === {{ $position }} && 'is-on'"></i>@endforeach
            </span>
        @else
            <x-store.product-image :product="$product" class="bf-img"/>
        @endif
        @if ($isDeal)
            <span class="bf-sticker"><b>-{{ $discount }}%</b><small>OFF</small></span>
        @endif
    </a>
    <x-store.social-actions :product="$product"/>
    <div class="bf-body">
        <p class="bf-label" @unless ($available) data-sold-out @endunless>{{ ! $available ? 'Agotado' : ($isDeal ? 'Black Friday' : 'Disponible') }}</p>
        <h3 class="bf-name"><a href="{{ $product->storeUrl() }}" wire:navigate class="after:absolute after:inset-0">{{ $product->name }}</a></h3>
        @if ($compareAt)<p class="bf-before">{{ \App\Support\Money::format($compareAt) }}</p>@endif
        <p class="bf-price">@if ($hasRange)<small>desde </small>@endif{{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/></p>
        @if ($saving > 0)<p class="bf-saving">Ahorras {{ \App\Support\Money::format($saving) }}</p>@endif
        @if ($available && $product->hasImmediateStock())<x-store.availability :immediate="true" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact class="relative z-10 self-start"/>@endif
        @include('store.themes.cards._actions', ['buyClass' => 'bf-buy', 'plusClass' => 'bf-plus', 'optionClass' => 'bf-buy w-full justify-center', 'buyLabel' => '¡Lo quiero!', 'wrapClass' => 'bf-actions'])
    </div>
</article>
