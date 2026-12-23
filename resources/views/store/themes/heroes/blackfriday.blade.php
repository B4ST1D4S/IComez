@php
    /*
     * Black Friday v2 «Neón» (ADR-019): violeta profundo, verde lima neón y blanco; títulos con
     * relieve 3D y letra pixelada. Diseño propio de IComez. Todo con datos reales:
     * «Hasta -X %» es el mayor descuento publicado (precio antes > precio) y la cuenta regresiva
     * aparece solo si una sección «Promociones» tiene fecha de fin.
     */
    $deals = app(\App\Support\StoreDeals::class);
    $maxDiscount = $deals->maxDiscountPercent();
    $endsAt = $deals->endsAt();
    $showcase = $deals->showcase($heroProducts, 4);
    $star = $showcase->first();
    $others = $showcase->slice(1, 3);
@endphp
<section class="bf-hero">
    <div class="bf-hero-grid" aria-hidden="true"></div>
    <div class="bf-hero-copy">
        <p class="bf-hero-kicker"><span class="bf-live"></span>{{ $section->displayEyebrow() ?? 'Temporada de ofertas' }}</p>
        <h1 class="bf-hero-title" aria-label="Black Friday">
            <span class="bf-word-3d" data-text="Black">Black</span>
            <span class="bf-word-pixel">Friday</span>
        </h1>
        <p class="bf-hero-text">{{ $section->subtitle ?: $section->displayTitle() }}</p>

        <div class="bf-hero-panels">
            @if ($maxDiscount)
                <p class="bf-hero-upto"><small>Hasta</small> <b>-{{ $maxDiscount }}%</b> <small>OFF</small></p>
            @endif
            @if ($endsAt)
                <div class="bf-countdown" x-data="{
                        end: {{ $endsAt->getTimestamp() * 1000 }}, d: '00', h: '00', m: '00', s: '00',
                        tick() { const left = Math.max(0, this.end - Date.now()); const pad = (n) => String(Math.floor(n)).padStart(2, '0');
                            this.d = pad(left / 864e5); this.h = pad(left / 36e5 % 24); this.m = pad(left / 6e4 % 60); this.s = pad(left / 1e3 % 60) },
                     }" x-init="tick(); setInterval(() => tick(), 1000)" aria-label="La promoción termina el {{ $endsAt->timezone('America/Bogota')->format('d/m/Y g:i a') }}">
                    <p>Termina en</p>
                    <div><b x-text="d">00</b><small>días</small></div>
                    <div><b x-text="h">00</b><small>horas</small></div>
                    <div><b x-text="m">00</b><small>min</small></div>
                    <div><b x-text="s">00</b><small>seg</small></div>
                </div>
            @endif
        </div>

        <div class="bf-hero-ctas">
            <a href="{{ $buttonUrl }}" class="bf-cta" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>
                <span class="bf-cta-icon"><x-heroicon-m-arrow-up-right class="size-4"/></span>{{ $section->button_label ?: 'Ver ofertas' }}
            </a>
            @if ($whatsapp)<a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="bf-cta-ghost"><x-store.whatsapp-icon class="size-5"/> Pide por WhatsApp</a>@endif
        </div>
    </div>

    @if ($star)
        {{-- Vitrina de ofertas: la mejor oferta en grande, dentro de un panel de vidrio con borde neón. --}}
        <div class="bf-hero-deals">
            @php($starOff = $deals->discountOf($star))
            <a href="{{ $star->storeUrl() }}" wire:navigate class="bf-star">
                <span class="bf-star-tag">{{ $starOff > 0 ? 'Oferta estrella' : 'Destacado' }}</span>
                @if ($starOff > 0)<span class="bf-star-off"><b>-{{ $starOff }}%</b><small>OFF</small></span>@endif
                <span class="bf-star-img"><x-store.product-image :product="$star"/></span>
                <span class="bf-star-info">
                    <x-store.sold-out-tag :product="$star" class="self-start"/>
                    <span class="bf-star-name">{{ $star->name }}</span>
                    <span class="bf-star-price">
                        {{ \App\Support\Money::format($star->storePrice()) }}
                        @if ($star->storeCompareAtPrice())<s>{{ \App\Support\Money::format($star->storeCompareAtPrice()) }}</s>@endif
                    </span>
                </span>
            </a>
            @foreach ($others as $product)
                @php($off = $deals->discountOf($product))
                <a href="{{ $product->storeUrl() }}" wire:navigate class="bf-deal">
                    <span class="bf-deal-img"><x-store.product-image :product="$product"/></span>
                    @if ($off > 0)<span class="bf-deal-off">-{{ $off }}%</span>@endif
                    <span class="bf-deal-name">{{ $product->name }}</span>
                    <span class="bf-deal-price">{{ \App\Support\Money::format($product->storePrice()) }}</span>
                    <x-store.sold-out-tag :product="$product"/>
                </a>
            @endforeach
        </div>
    @endif
</section>
