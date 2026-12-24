{{--
    Vitrina Social (ADR-019/020): tarjeta vertical a pantalla, foto a sangre con fondo
    difuminado, botones sociales en la barra lateral y compra abajo. Al tocar la foto se abre
    el feed «Descubre» empezando por este producto (o la ficha, si «Descubre» está apagado).

    Con varias fotos se reproducen solas «tipo video»: acercamiento lento y fundido entre fotos,
    con barras de progreso arriba. Solo mientras la tarjeta está en pantalla; las fotos extra se
    descargan la primera vez que empieza; sin movimiento si el equipo pide «reducir animaciones».
    El tiempo por foto se ajusta en el panel (SocialSettings::slideMs).

    Si el producto tiene video corto, se ve el video (en silencio, en bucle) en lugar de las fotos:
    se descarga y reproduce solo mientras está en pantalla; la portada es la foto principal.
--}}
@php
    $socialSettings = app(\App\Support\SocialSettings::class);
    $slideMs = $socialSettings->slideMs();
    $videoUrl = $product->videoUrl();
    $openUrl = $socialSettings->feedEnabled()
        ? route('store.discover', ['producto' => $product->slug])
        : $product->storeUrl();
    $slides = $images->take(6)->values();
    $multi = ! $videoUrl && $slides->count() > 1;
@endphp
<article {{ $attributes->class(['st-tcard sc-card group', 'is-soldout' => ! $available]) }} style="--sc-slide: {{ $slideMs }}ms"
    @if ($videoUrl)
        x-data="{ still: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            play() { if (this.still) return; const video = this.$refs.video; video.preload = 'auto'; video.play().catch(() => {}) },
            stop() { this.$refs.video.pause() } }"
        x-intersect:enter.threshold.50="play()" x-intersect:leave="stop()"
    @elseif ($multi)
        x-data="{
            i: 0, n: {{ $slides->count() }}, armed: false, timer: null,
            still: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
            play() { if (this.timer || this.still) return; this.armed = true; this.timer = setInterval(() => this.i = (this.i + 1) % this.n, {{ $slideMs }}) },
            stop() { clearInterval(this.timer); this.timer = null },
        }"
        x-intersect:enter.threshold.50="play()" x-intersect:leave="stop()"
    @endif
>
    <a href="{{ $openUrl }}" wire:navigate class="sc-media" aria-label="Ver {{ $product->name }}">
        @if ($videoUrl)
            @if ($primary = $product->primaryImage())
                <img src="{{ $primary->url() }}" alt="" aria-hidden="true" class="sc-bg" loading="lazy">
            @endif
            <video x-ref="video" class="sc-img sc-video" src="{{ $videoUrl }}" @if ($primary) poster="{{ $primary->url() }}" @endif
                   muted loop playsinline preload="none" disablepictureinpicture aria-label="Video de {{ $product->name }}"></video>
        @elseif ($multi)
            @foreach ($slides as $position => $image)
                <span class="sc-slide sc-slide-{{ $position % 4 }}" :class="i === {{ $position }} && 'is-on'" @if ($position === 0) data-first @endif>
                    <img @if ($position === 0) src="{{ $image->url() }}" @else x-bind:src="armed ? @js($image->url()) : null" @endif alt="" aria-hidden="true" class="sc-bg" loading="lazy">
                    <img @if ($position === 0) src="{{ $image->url() }}" @else x-bind:src="armed ? @js($image->url()) : null" @endif
                         alt="{{ $position === 0 ? ($image->alt ?: $product->name) : '' }}" class="sc-img" loading="lazy" decoding="async">
                </span>
            @endforeach
        @else
            @if ($primary = $product->primaryImage())
                <img src="{{ $primary->url() }}" alt="" aria-hidden="true" class="sc-bg" loading="lazy">
            @endif
            <x-store.product-image :product="$product" class="sc-img"/>
        @endif
        @if ($videoUrl)<span class="sc-video-tag" aria-hidden="true"><x-heroicon-s-video-camera class="size-3.5"/> Video</span>@endif
        <span class="sc-play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5.5v13l10.5-6.5L8 5.5Z"/></svg></span>
    </a>
    @if ($multi)
        {{-- Barras de progreso tipo historia: la activa se llena; las anteriores quedan llenas. --}}
        <div class="sc-bars" aria-hidden="true">
            @foreach ($slides as $position => $image)
                <span><i :class="i === {{ $position }} ? (timer ? 'is-run' : 'is-done') : (i > {{ $position }} ? 'is-done' : '')"></i></span>
            @endforeach
        </div>
    @endif
    <div class="sc-badges">
        @if ($isNew)<span class="sc-badge">Nuevo</span>@endif
        @if ($discount && $discount > 0)<span class="sc-badge sc-badge-hot">-{{ $discount }}%</span>@endif
    </div>
    <x-store.supplier-mark :product="$product"/>
    <x-store.social-actions :product="$product" variant="rail"/>
    <div class="sc-info">
        <p class="sc-handle">{{ '@'.\Illuminate\Support\Str::slug($product->brand?->name ?? 'icomez', '') }}</p>
        <h3 class="sc-name"><a href="{{ $product->storeUrl() }}" wire:navigate>{{ $product->name }}</a></h3>
        <p class="sc-price">
            @if ($hasRange)<small>desde </small>@endif{{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/>
            @if ($compareAt)<s>{{ \App\Support\Money::format($compareAt) }}</s>@endif
        </p>
        <x-store.sold-out-tag :available="$available" class="relative z-10 self-start"/>
        @if ($available && $product->hasImmediateStock())<x-store.availability :immediate="true" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact class="relative z-10 self-start"/>@endif
        @include('store.themes.cards._actions', ['buyClass' => 'sc-buy', 'plusClass' => 'sc-plus', 'optionClass' => 'sc-buy', 'wrapClass' => 'sc-actions'])
    </div>
</article>
