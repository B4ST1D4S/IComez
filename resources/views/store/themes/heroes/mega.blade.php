{{-- Mega Market (ADR-019): banner principal con accesos rápidos al lado, estilo gran marketplace. --}}
<section class="mg-hero">
    <a href="{{ $buttonUrl }}" class="mg-hero-banner" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>
        @if ($image)<img src="{{ $image }}" alt="" class="mg-hero-bg" fetchpriority="high">@endif
        <div class="mg-hero-copy">
            <p class="mg-hero-eyebrow">{{ $section->displayEyebrow() ?? 'Tienda en línea' }}</p>
            <h1 class="mg-hero-title">{{ $section->displayTitle() }}</h1>
            @if ($section->subtitle)<p class="mg-hero-text">{{ $section->subtitle }}</p>@endif
            <span class="mg-hero-cta">{{ $section->button_label ?: 'Ver la tienda' }} <x-heroicon-m-arrow-right class="size-4"/></span>
        </div>
        @unless ($image)
            <div class="mg-hero-products" aria-hidden="true">
                @foreach ($heroProducts->take(3) as $product)
                    <span class="mg-hero-product"><x-store.product-image :product="$product"/></span>
                @endforeach
            </div>
        @endunless
    </a>
    <div class="mg-hero-side">
        <a href="{{ route('store.catalog', ['orden' => 'nuevos']) }}" wire:navigate class="mg-tile mg-tile-a">
            <x-heroicon-o-sparkles class="size-7"/><span><b>Recién llegados</b>Lo último del catálogo</span>
        </a>
        <a href="{{ route('store.catalog', ['orden' => 'menor-precio']) }}" wire:navigate class="mg-tile mg-tile-b">
            <x-heroicon-o-tag class="size-7"/><span><b>Mejores precios</b>Ordenado de menor a mayor</span>
        </a>
        <div class="mg-tile mg-tile-c">
            <x-heroicon-o-shield-check class="size-7"/><span><b>Compra segura</b>Pagas cuando confirmamos</span>
        </div>
    </div>
</section>
