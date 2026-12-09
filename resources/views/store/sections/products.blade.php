@use('App\Enums\StoreSectionType')
@php
    /** @var \App\Models\StoreSection $section */
    $moreUrl = $section->button_url ?: match ($section->type) {
        StoreSectionType::NewArrivals => route('store.catalog', ['orden' => 'nuevos']),
        StoreSectionType::Category => $section->category ? route('store.category', $section->category->slug) : null,
        default => null,
    };
@endphp
{{-- Bloque de productos (ADR-015): promociones, recién llegados, tendencia, destacados, categoría o selección a mano. --}}
<section class="st-products mx-auto mt-14 max-w-7xl px-4 sm:mt-20 sm:px-6 lg:px-8">
    <div class="flex items-end justify-between gap-4">
        <div>
            @if ($eyebrow = $section->displayEyebrow())<p class="eyebrow">{{ $eyebrow }}</p>@endif
            <h2 class="st-heading mt-3 font-display text-2xl font-semibold tracking-tight sm:text-3xl">{{ $section->displayTitle() ?? $section->category?->name }}</h2>
            @if ($section->subtitle)<p class="mt-2 max-w-2xl text-sm text-ink-500 sm:text-base">{{ $section->subtitle }}</p>@endif
        </div>
        @if ($moreUrl)
            <a href="{{ $moreUrl }}" class="shrink-0 text-sm font-semibold text-volt-600 hover:text-volt-700" @if (str_starts_with($moreUrl, url('/'))) wire:navigate @endif>{{ $section->button_label ?: 'Ver más' }} →</a>
        @endif
    </div>
    <div class="st-grid mt-6 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
        @foreach ($products as $product)
            <x-store.product-card :product="$product" wire:key="s{{ $section->id ?? $section->type->value }}-{{ $product->id }}"/>
        @endforeach
    </div>
</section>
