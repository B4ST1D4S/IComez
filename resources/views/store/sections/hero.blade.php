@php
    /** @var \App\Models\StoreSection $section */
    $image = $section->imageUrl();
    $buttonUrl = $section->button_url ?: route('store.catalog');
    $whatsapp = \App\Support\WhatsApp::link(app(\App\Support\Storefront::class)->whatsappNumber(), 'Hola IComez, necesito asesoría para una compra.');
    $heroTheme = \App\Support\ActiveStoreTheme::get();
    $themedHero = $heroTheme !== \App\Enums\StoreTheme::Original ? 'store.themes.heroes.'.$heroTheme->value : null;
@endphp
@if ($themedHero && view()->exists($themedHero))
    {{-- Portada propia del tema visual (ADR-019), con los mismos datos de la sección. --}}
    @include($themedHero)
@else
{{-- Portada (ADR-015): rótulo, título, texto, botones e imagen (o un mosaico con productos reales). --}}
<section class="st-hero mx-auto grid max-w-7xl items-center gap-10 px-4 pt-8 pb-6 sm:px-6 sm:pt-14 lg:grid-cols-[1.05fr_1fr] lg:gap-14 lg:px-8 lg:pt-20">
    <div>
        @if ($eyebrow = $section->displayEyebrow())
            <p class="eyebrow">{{ $eyebrow }}</p>
        @endif
        <h1 class="st-hero-title mt-5 font-display text-4xl leading-[1.05] font-semibold tracking-tight text-ink-950 sm:text-5xl lg:text-6xl">{{ $section->displayTitle() }}</h1>
        @if ($section->subtitle)
            <p class="mt-5 max-w-xl text-base leading-relaxed text-ink-600 sm:text-lg">{{ $section->subtitle }}</p>
        @endif
        <div class="mt-8 flex flex-wrap gap-3">
            <a href="{{ $buttonUrl }}" class="btn-primary px-7 py-3.5 text-base" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>
                {{ $section->button_label ?: 'Ver la tienda' }} <x-heroicon-m-arrow-right class="size-5"/>
            </a>
            @if ($whatsapp)
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn-ghost px-6 py-3.5 text-base">
                    <x-store.whatsapp-icon class="size-5 text-[#25D366]"/> Asesoría por WhatsApp
                </a>
            @endif
        </div>
        <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm font-medium text-ink-700">
            <li class="flex items-center gap-2"><x-heroicon-s-truck class="size-4 text-volt-600"/> Entrega a domicilio</li>
            <li class="flex items-center gap-2"><x-heroicon-s-lock-closed class="size-4 text-volt-600"/> Pagas al confirmar</li>
            <li class="flex items-center gap-2"><x-heroicon-s-chat-bubble-left-right class="size-4 text-volt-600"/> Soporte cercano</li>
        </ul>
    </div>

    @if ($image)
        <div class="st-hero-media relative">
            <img src="{{ $image }}" alt="" class="aspect-[4/3] w-full rounded-[2rem] border border-ink-200/70 object-cover shadow-soft lg:aspect-[5/6]" fetchpriority="high">
        </div>
    @elseif ($heroProducts->isNotEmpty())
        {{-- Sin imagen: mosaico con fotos de productos publicados. --}}
        <div class="st-hero-media grid grid-cols-2 gap-3 sm:gap-4" aria-hidden="true">
            @foreach ($heroProducts as $index => $product)
                <a href="{{ $product->storeUrl() }}" wire:navigate tabindex="-1"
                   @class(['card group overflow-hidden p-3 sm:p-4', 'translate-y-6' => $index % 2 === 1])>
                    <div class="aspect-square overflow-hidden rounded-2xl bg-surface">
                        <x-store.product-image :product="$product" class="transition duration-500 group-hover:scale-[1.04]"/>
                    </div>
                    <p class="mt-3 truncate text-xs font-medium text-ink-600">{{ $product->name }}</p>
                    <p class="font-display text-sm font-semibold">{{ \App\Support\Money::format($product->storePrice()) }}</p>
                    <x-store.sold-out-tag :product="$product" class="mt-1"/>
                </a>
            @endforeach
        </div>
    @endif
</section>
@endif
