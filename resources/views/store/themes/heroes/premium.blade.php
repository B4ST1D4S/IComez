{{-- Premium Store (ADR-019): portada partida, editorial, con una sola foto protagonista. --}}
@php($spotlight = $heroProducts->first())
<section class="pm-hero">
    <div class="pm-hero-copy">
        <p class="pm-hero-eyebrow">{{ $section->displayEyebrow() ?? 'Colección' }}</p>
        <h1 class="pm-hero-title">{{ $section->displayTitle() }}</h1>
        @if ($section->subtitle)<p class="pm-hero-text">{{ $section->subtitle }}</p>@endif
        <div class="pm-hero-ctas">
            <a href="{{ $buttonUrl }}" class="pm-cta" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>{{ $section->button_label ?: 'Descubrir la colección' }}</a>
            @if ($whatsapp)<a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="pm-cta-link">Asesoría personal →</a>@endif
        </div>
        <p class="pm-hero-note">Entrega en Cali y alrededores en 1 a 3 días hábiles · Pagas cuando confirmamos</p>
    </div>
    <div class="pm-hero-visual">
        @if ($image)
            <img src="{{ $image }}" alt="" fetchpriority="high">
        @elseif ($spotlight)
            <a href="{{ $spotlight->storeUrl() }}" wire:navigate class="pm-spot" tabindex="-1">
                <x-store.product-image :product="$spotlight" eager/>
                <span class="pm-spot-caption"><em>{{ $spotlight->name }}</em> · {{ \App\Support\Money::format($spotlight->storePrice()) }}</span>
            </a>
        @endif
    </div>
</section>
