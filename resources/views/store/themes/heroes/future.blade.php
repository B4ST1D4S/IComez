{{-- Future Market (ADR-019): portada 3D con piso de cuadrícula, orbe de luz y productos flotando. --}}
<section class="fx-hero">
    <div class="fx-hero-floor" aria-hidden="true"></div>
    <div class="fx-hero-orb" aria-hidden="true"></div>
    <div class="fx-hero-inner">
        <div class="fx-hero-copy">
            <p class="fx-chip"><span class="fx-dot"></span>{{ $section->displayEyebrow() ?? 'Tienda en línea' }}</p>
            <h1 class="fx-hero-title">{{ $section->displayTitle() }}</h1>
            @if ($section->subtitle)<p class="fx-hero-text">{{ $section->subtitle }}</p>@endif
            <div class="fx-hero-ctas">
                <a href="{{ $buttonUrl }}" class="fx-cta" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>
                    {{ $section->button_label ?: 'Explorar la tienda' }} <x-heroicon-m-arrow-right class="size-5"/>
                </a>
                @if ($whatsapp)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="fx-cta-ghost"><x-store.whatsapp-icon class="size-5"/> Asesoría</a>
                @endif
            </div>
            <dl class="fx-stats">
                <div><dt>Entrega</dt><dd>1 a 3 días hábiles</dd></div>
                <div><dt>Pago</dt><dd>Al confirmar</dd></div>
                <div><dt>Soporte</dt><dd>WhatsApp</dd></div>
            </dl>
        </div>
        <div class="fx-hero-stage" aria-hidden="true">
            @if ($image)
                <img src="{{ $image }}" alt="" class="fx-hero-image" fetchpriority="high">
            @else
                @foreach ($heroProducts->take(3) as $index => $product)
                    <a href="{{ $product->storeUrl() }}" wire:navigate tabindex="-1" class="fx-float fx-float-{{ $index }}">
                        <span class="fx-float-img"><x-store.product-image :product="$product"/></span>
                        <span class="fx-float-name">{{ $product->name }}</span>
                        <span class="fx-float-price">{{ \App\Support\Money::format($product->storePrice()) }}</span>
                        <x-store.sold-out-tag :product="$product"/>
                    </a>
                @endforeach
            @endif
        </div>
    </div>
</section>
