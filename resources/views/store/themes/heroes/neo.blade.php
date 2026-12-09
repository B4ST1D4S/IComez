{{-- Neo Commerce (ADR-019): campaña con tipografía gigante sobre un collage de fotos. --}}
<section class="nc-hero">
    <div class="nc-hero-collage" aria-hidden="true">
        @if ($image)
            <img src="{{ $image }}" alt="" class="nc-hero-full" fetchpriority="high">
        @else
            @foreach ($heroProducts->take(4) as $index => $product)
                <span class="nc-hero-tile nc-hero-tile-{{ $index }}"><x-store.product-image :product="$product"/></span>
            @endforeach
        @endif
    </div>
    <div class="nc-hero-copy">
        <p class="nc-hero-eyebrow">{{ $section->displayEyebrow() ?? 'Nueva temporada' }}</p>
        <h1 class="nc-hero-title">{{ $section->displayTitle() }}</h1>
        <div class="nc-hero-ctas">
            <a href="{{ $buttonUrl }}" class="nc-cta" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>{{ $section->button_label ?: 'Comprar ahora' }}</a>
            @if ($whatsapp)<a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="nc-cta-ghost">Asesoría</a>@endif
        </div>
    </div>
    <div class="nc-hero-marquee" aria-hidden="true">
        <span>{{ $section->displayTitle() }} ✦ {{ $section->displayTitle() }} ✦ {{ $section->displayTitle() }} ✦ {{ $section->displayTitle() }} ✦</span>
    </div>
</section>
