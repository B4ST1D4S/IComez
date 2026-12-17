@php
    /** @var \App\Models\Product $product */
    $images = $product->images;
    $videoUrl = $product->videoUrl();
    $videoOffset = $videoUrl ? 1 : 0;
    $galleryCount = $images->count() + $videoOffset;
    $price = $product->storePrice();
    $description = $product->seo_description ?: ($product->short_description ?: \Illuminate\Support\Str::limit(strip_tags((string) $product->description), 155));
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $product->name,
        'sku' => $product->code,
        'description' => $description ?: $product->name,
        'image' => $images->map->url()->values()->all(),
        'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null,
        'offers' => [
            '@type' => 'Offer',
            'priceCurrency' => 'COP',
            'price' => $price,
            'availability' => $product->isAvailableInStore() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'url' => $product->storeUrl(),
        ],
    ];
@endphp
<x-layouts::store :title="$product->seo_title ?: $product->name" :description="$description" :image="$images->first()?->url()">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode(array_filter($jsonLd), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    </x-slot:head>

    @php($backUrl = $product->category ? route('store.category', $product->category->slug) : route('store.catalog'))
    <div class="mx-auto max-w-7xl px-4 pt-3 sm:px-6 sm:pt-6 lg:px-8">
        <nav class="hidden flex-wrap sm:flex items-center gap-1.5 text-sm text-ink-500" aria-label="Ruta">
            <a href="{{ $backUrl }}" x-data @click.prevent="icomezBack(@js($backUrl))"
               class="mr-3 inline-flex items-center gap-1.5 rounded-full border border-ink-200 bg-surface py-1.5 pr-3.5 pl-2.5 font-medium text-ink-800 transition hover:border-ink-400">
                <x-heroicon-m-arrow-left class="size-4"/> Volver
            </a>
            <a href="{{ route('store.home') }}" class="hover:text-ink-900" wire:navigate>Inicio</a>
            @if ($product->category?->parent)
                <x-heroicon-m-chevron-right class="size-4 text-ink-300"/>
                <a href="{{ route('store.category', $product->category->parent->slug) }}" class="hover:text-ink-900" wire:navigate>{{ $product->category->parent->name }}</a>
            @endif
            @if ($product->category)
                <x-heroicon-m-chevron-right class="size-4 text-ink-300"/>
                <a href="{{ route('store.category', $product->category->slug) }}" class="hover:text-ink-900" wire:navigate>{{ $product->category->name }}</a>
            @endif
        </nav>

        <div class="st-product grid gap-6 sm:mt-6 sm:gap-8 lg:grid-cols-2 lg:gap-14">
            {{--
                Galería: en celular las fotos van a todo el ancho y se pasan con el dedo
                (scroll-snap nativo, fluido y sin librerías); en PC, foto grande con miniaturas.
            --}}
            <div x-data="{
                    active: 0,
                    go(index) { this.active = index; const strip = this.$refs.strip; strip.scrollTo({ left: strip.clientWidth * index, behavior: 'smooth' }) },
                    sync() { const strip = this.$refs.strip; this.active = Math.round(strip.scrollLeft / Math.max(strip.clientWidth, 1)) },
                 }" class="min-w-0 max-sm:-mx-4 lg:sticky lg:top-28 lg:self-start">
                <div class="relative overflow-hidden bg-surface sm:rounded-card sm:border sm:border-ink-100 sm:shadow-soft">
                    <div x-ref="strip" x-on:scroll.debounce.60ms="sync()" class="no-scrollbar flex aspect-square snap-x snap-mandatory overflow-x-auto">
                        @if ($videoUrl)
                            {{-- Video corto (ADR-020): primero, en silencio y en bucle; se pausa cuando no se ve. --}}
                            <div class="h-full w-full shrink-0 snap-center bg-black sm:p-0" x-data
                                 x-intersect:enter.threshold.50="matchMedia('(prefers-reduced-motion: reduce)').matches || $refs.video.play().catch(() => {})" x-intersect:leave="$refs.video.pause()">
                                <video x-ref="video" src="{{ $videoUrl }}" @if ($images->first()) poster="{{ $images->first()->url() }}" @endif
                                       class="h-full w-full object-contain" muted loop playsinline controls preload="metadata" aria-label="Video de {{ $product->name }}"></video>
                            </div>
                        @endif
                        @forelse ($images as $index => $image)
                            <div class="h-full w-full shrink-0 snap-center p-4 sm:p-6">
                                <x-store.product-image :product="$product" :image="$image" :eager="$index === 0" sizes="(min-width: 1024px) 50vw, 100vw"/>
                            </div>
                        @empty
                            <div class="h-full w-full shrink-0 p-4 sm:p-6"><x-store.product-image :product="$product" class="rounded-2xl"/></div>
                        @endforelse
                    </div>
                    {{-- En celular: botón flotante para volver a la lista, al alcance del pulgar. --}}
                    <a href="{{ $backUrl }}" x-data @click.prevent="icomezBack(@js($backUrl))" aria-label="Volver a la lista"
                       class="absolute top-3 left-3 grid size-10 place-items-center rounded-full bg-black/60 text-white shadow-lg backdrop-blur sm:hidden">
                        <x-heroicon-m-arrow-left class="size-5"/>
                    </a>
                    @if ($galleryCount > 1)
                        <span class="pointer-events-none absolute top-3 right-3 rounded-full bg-black/60 px-2.5 py-1 text-xs font-semibold text-white tabular-nums sm:hidden"
                              x-text="(active + 1) + ' / {{ $galleryCount }}'">1 / {{ $galleryCount }}</span>
                        <div class="absolute inset-x-0 bottom-3 flex justify-center gap-1.5 sm:hidden" aria-hidden="true">
                            @for ($index = 0; $index < $galleryCount; $index++)
                                <span class="h-1.5 rounded-full transition-all duration-300" x-bind:class="active === {{ $index }} ? 'w-5 bg-volt-500' : 'w-1.5 bg-ink-300'"></span>
                            @endfor
                        </div>
                    @endif
                </div>
                @if ($galleryCount > 1)
                    <div class="no-scrollbar mt-3 hidden gap-2 overflow-x-auto sm:flex">
                        @if ($videoUrl)
                            <button type="button" @click="go(0)" aria-label="Ver video"
                                    :class="active === 0 ? 'border-volt-500 ring-4 ring-volt-500/15' : 'border-ink-100 hover:border-ink-300'"
                                    class="relative grid size-20 shrink-0 place-items-center overflow-hidden rounded-xl border bg-black text-white transition">
                                @if ($images->first())<img src="{{ $images->first()->url() }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-60" loading="lazy">@endif
                                <x-heroicon-s-play class="relative size-7"/>
                            </button>
                        @endif
                        @foreach ($images as $index => $image)
                            <button type="button" @click="go({{ $index + $videoOffset }})" aria-label="Ver imagen {{ $index + 1 }}"
                                    :class="active === {{ $index + $videoOffset }} ? 'border-volt-500 ring-4 ring-volt-500/15' : 'border-ink-100 hover:border-ink-300'"
                                    class="size-20 shrink-0 overflow-hidden rounded-xl border bg-surface p-1.5 transition">
                                <img src="{{ $image->thumbUrl() }}" alt="" class="h-full w-full object-contain" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Información y compra --}}
            <div class="st-buybox min-w-0">
                @if ($product->brand)
                    <p class="text-sm font-semibold tracking-wide text-volt-600 uppercase">{{ $product->brand->name }}</p>
                @endif
                <h1 class="mt-1 font-display text-2xl leading-tight font-semibold tracking-tight text-ink-950 sm:text-4xl">{{ $product->name }}</h1>
                @if ($product->short_description)
                    <p class="mt-4 text-lg leading-relaxed text-ink-600">{{ $product->short_description }}</p>
                @endif

                <livewire:store.add-to-cart :product="$product" />

                <x-store.social-actions :product="$product" variant="page" class="mt-4"/>

                @if ($sellerLink ?? null)
                    {{-- Vendedor con sesión (ADR-017): compartir este producto con su enlace. --}}
                    <div class="mt-6 rounded-2xl border border-dashed border-volt-300 bg-volt-50/60 p-4"
                         x-data="{ copied: false }">
                        <p class="flex items-center gap-2 text-sm font-semibold text-ink-800"><x-heroicon-o-megaphone class="size-5 text-volt-600"/> Compartir con mi enlace</p>
                        <p class="mt-1 text-xs text-ink-500">Lo que compren desde este enlace queda a tu nombre con tu comisión.</p>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <button type="button" class="btn-ghost justify-center py-2 text-sm"
                                    @click="navigator.clipboard.writeText(@js($sellerLink)); copied = true; setTimeout(() => copied = false, 1500)">
                                <x-heroicon-o-clipboard-document class="size-4"/> <span x-text="copied ? '¡Copiado!' : 'Copiar enlace'">Copiar enlace</span>
                            </button>
                            <a href="{{ \App\Support\WhatsApp::share($product->name.' 👉 '.$sellerLink) }}" target="_blank" rel="noopener" class="btn-whatsapp justify-center py-2 text-sm">
                                <x-store.whatsapp-icon class="size-4"/> WhatsApp
                            </a>
                        </div>
                    </div>
                @endif

                <dl class="mt-8 grid gap-3 rounded-2xl bg-surface p-5 text-sm ring-1 ring-ink-100 sm:grid-cols-2">
                    <div class="flex gap-3"><x-heroicon-o-shield-check class="size-5 shrink-0 text-volt-500"/><div><dt class="font-semibold">Pago seguro</dt><dd class="text-ink-500">Transferencia, Nequi o contra entrega. Cobramos solo cuando confirmamos tu pedido.</dd></div></div>
                    <div class="flex gap-3"><x-heroicon-o-truck class="size-5 shrink-0 text-volt-500"/><div><dt class="font-semibold">Entrega local</dt><dd class="text-ink-500">Cali y alrededores. Costo según tu zona.</dd></div></div>
                </dl>
            </div>
        </div>

        @if ($product->description || ! empty($product->specifications))
            <div class="mt-12 grid gap-10 lg:mt-16 lg:grid-cols-[1.4fr_1fr]">
                @if ($product->description)
                    <section>
                        <h2 class="font-display text-xl font-semibold">Descripción</h2>
                        <div class="mt-4 space-y-3 leading-relaxed whitespace-pre-line text-ink-700">{{ $product->description }}</div>
                    </section>
                @endif
                @if (! empty($product->specifications))
                    <section>
                        <h2 class="font-display text-xl font-semibold">Características</h2>
                        <dl class="mt-4 divide-y divide-ink-100 overflow-hidden rounded-2xl bg-surface ring-1 ring-ink-100">
                            @foreach ($product->specifications as $spec)
                                @if (filled($spec['label'] ?? null))
                                    <div class="grid grid-cols-2 gap-4 px-5 py-3 text-sm">
                                        <dt class="text-ink-500">{{ $spec['label'] }}</dt>
                                        <dd class="font-medium text-ink-900">{{ $spec['value'] ?? '' }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </section>
                @endif
            </div>
        @endif

        @if ($related->isNotEmpty())
            <section class="mt-14 lg:mt-20">
                <h2 class="font-display text-2xl font-semibold tracking-tight">También te puede gustar</h2>
                <div class="st-grid mt-6 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                    @foreach ($related as $item)
                        <x-store.product-card :product="$item"/>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts::store>
