@php
    /* Vitrina Social (ADR-019/020): llamado a «Descubre» con un celular de muestra. */
    $feedOn = app(\App\Support\SocialSettings::class)->feedEnabled();
    $phoneProduct = $heroProducts->first();
@endphp
<section class="sc-hero">
    <div class="sc-hero-main">
        <div class="sc-hero-copy">
            <p class="sc-hero-eyebrow"><span class="sc-live-dot"></span> {{ $section->displayEyebrow() ?? 'En vivo en IComez' }}</p>
            <h1 class="sc-hero-title">{{ $section->displayTitle() }}</h1>
            @if ($section->subtitle)<p class="sc-hero-text">{{ $section->subtitle }}</p>@endif
            <div class="sc-hero-ctas">
                @if ($feedOn)
                    <a href="{{ route('store.discover') }}" wire:navigate class="sc-cta"><x-heroicon-s-play class="size-5"/> Desliza y descubre</a>
                @endif
                <a href="{{ $buttonUrl }}" class="sc-cta-ghost" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>{{ $section->button_label ?: 'Ver la tienda' }}</a>
            </div>
            <p class="sc-hero-note">Dale ♥ a lo que te guste, guárdalo para después y compártelo con quien quieras.</p>
        </div>
        @if ($phoneProduct)
            <a href="{{ $feedOn ? route('store.discover', ['producto' => $phoneProduct->slug]) : $phoneProduct->storeUrl() }}" wire:navigate class="sc-phone" aria-label="Ver {{ $phoneProduct->name }}">
                <span class="sc-phone-screen">
                    <x-store.product-image :product="$phoneProduct" class="sc-phone-img"/>
                    <span class="sc-phone-rail" aria-hidden="true"><i>♥</i><i>▮</i><i>➦</i></span>
                    <span class="sc-phone-info"><b>{{ $phoneProduct->name }}</b>{{ \App\Support\Money::format($phoneProduct->storePrice()) }}</span>
                </span>
            </a>
        @endif
    </div>
</section>
