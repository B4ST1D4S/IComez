{{--
    «Descubre» (ADR-020): feed vertical a pantalla completa. Diseño propio de IComez (no copia
    ninguna red social): fotos con fondo difuminado, barra lateral de vidrio y compra abajo.
--}}
@php
    $slideMs = app(\App\Support\SocialSettings::class)->slideMs();
@endphp
<div class="dc" style="--sc-slide: {{ $slideMs }}ms" x-data="{
        hint: ! localStorage.getItem('icomez-dc-hint'),
        hide() { this.hint = false; localStorage.setItem('icomez-dc-hint', '1') },
        go(step) { const feed = this.$refs.feed; feed.scrollBy({ top: step * feed.clientHeight, behavior: 'smooth' }); this.hide() },
     }"
     x-on:keydown.down.window.prevent="go(1)" x-on:keydown.up.window.prevent="go(-1)">
    <header class="dc-top">
        <a href="{{ route('store.catalog') }}" wire:navigate class="dc-top-btn" aria-label="Volver a la tienda"><x-heroicon-m-arrow-left class="size-5"/></a>
        <p class="dc-top-title"><x-heroicon-s-play-circle class="size-5"/> Descubre</p>
        <a href="{{ route('store.saved') }}" wire:navigate class="dc-top-btn" aria-label="Mis guardados"><x-heroicon-o-bookmark class="size-5"/></a>
    </header>

    <div class="dc-feed" x-ref="feed" x-on:scroll.passive.throttle.400ms="hint && $el.scrollTop > 40 && hide()">
        @forelse ($this->products as $index => $product)
            @php
                $images = $product->images->take(8)->values();
                $price = $product->storePrice();
                $compareAt = $product->storeCompareAtPrice();
                $available = $product->isAvailableInStore();
                $sellableVariants = $product->storeVariants()->filter(fn ($variant) => $variant->isSellable());
                $discount = $compareAt ? (int) round(100 - ($price * 100 / $compareAt)) : null;
                $videoUrl = $product->videoUrl();
                $slideCount = $images->count() + ($videoUrl ? 1 : 0);
            @endphp
            {{--
                Las fotos pasan solas «tipo video» mientras el producto está en pantalla; tocar o deslizar pausa unos segundos.
                Si hay video corto va primero: se reproduce completo (en silencio) y al terminar siguen las fotos.
            --}}
            <section class="dc-slide" wire:key="dc-{{ $product->id }}" x-data="{ photo: 0, count: {{ $slideCount }}, hasVideo: {{ $videoUrl ? 'true' : 'false' }}, videoProgress: 0, burst: false, lastTap: 0, auto: null, resume: null, visible: false,
                    still: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                    like() { if (! $store.social?.get({{ $product->id }}).like) { $store.social.toggle({{ $product->id }}, 'like') } this.burst = true; setTimeout(() => this.burst = false, 700) },
                    tap(event) { const now = Date.now(); if (now - this.lastTap < 300) { this.like() } this.lastTap = now },
                    onVideo() { return this.hasVideo && this.photo === 0 },
                    start() {
                        if (this.still) return;
                        if (this.onVideo()) { clearInterval(this.auto); this.auto = null; this.$refs.video.play().catch(() => {}); return }
                        if (this.auto || this.count < 2) return;
                        this.auto = setInterval(() => this.next(), {{ $slideMs }});
                    },
                    stop() { clearInterval(this.auto); this.auto = null; this.$refs.video?.pause() },
                    next() { const strip = this.$refs.photos; strip.scrollTo({ left: strip.clientWidth * ((this.photo + 1) % this.count), behavior: 'smooth' }) },
                    hold() { this.stop(); clearTimeout(this.resume); this.resume = setTimeout(() => { this.resume = null; this.start() }, 6000) },
                    ended() { if (this.count > 1) { this.next() } else { this.$refs.video.play() } },
                 }" x-intersect:enter.threshold.60="visible = true; start()" x-intersect:leave="visible = false; stop(); clearTimeout(resume)"
                 x-effect="if (visible && hasVideo && ! resume) { if (photo === 0) { start() } else { $refs.video.pause(); auto || start() } }">
                {{-- Fotos: se pasan de lado; doble toque = me gusta. --}}
                <div class="dc-photos" x-ref="photos" @click="tap($event)" @pointerdown="hold()"
                     x-on:scroll.passive.throttle.120ms="photo = Math.round($el.scrollLeft / $el.clientWidth)">
                    @if ($videoUrl)
                        <figure class="dc-photo dc-video">
                            @if ($poster = $images->first())<img src="{{ $poster->url() }}" alt="" class="dc-photo-bg" aria-hidden="true">@endif
                            <video x-ref="video" class="dc-photo-img" src="{{ $videoUrl }}" @if ($poster) poster="{{ $poster->url() }}" @endif muted playsinline
                                   preload="{{ $index < 2 ? 'metadata' : 'none' }}" disablepictureinpicture aria-label="Video de {{ $product->name }}"
                                   x-on:ended="ended()" x-on:timeupdate="videoProgress = $el.duration ? ($el.currentTime / $el.duration) * 100 : 0"></video>
                        </figure>
                    @endif
                    @foreach ($images as $position => $image)
                        @php($slideIndex = $position + ($videoUrl ? 1 : 0))
                        <figure class="dc-photo dc-photo-{{ $position % 4 }}" :class="photo === {{ $slideIndex }} && 'is-on'">
                            <img src="{{ $image->url() }}" alt="" class="dc-photo-bg" aria-hidden="true" loading="{{ $index < 2 ? 'eager' : 'lazy' }}">
                            <img src="{{ $image->url() }}" alt="{{ $position === 0 ? ($image->alt ?: $product->name) : '' }}" class="dc-photo-img" loading="{{ $index < 2 ? 'eager' : 'lazy' }}" decoding="async">
                        </figure>
                    @endforeach
                </div>
                <span class="dc-burst" x-show="burst" x-transition.opacity.duration.300ms aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12 20.5s-7.5-4.4-9.3-9.1C1.5 8.2 3.6 4.5 7.1 4.5c2 0 3.6 1.1 4.9 2.8 1.3-1.7 2.9-2.8 4.9-2.8 3.5 0 5.6 3.7 4.4 6.9-1.8 4.7-9.3 9.1-9.3 9.1Z"/></svg>
                </span>
                @if ($slideCount > 1)
                    <div class="dc-bars" aria-hidden="true">
                        @if ($videoUrl)
                            {{-- La barra del video avanza con el video real. --}}
                            <span><i :class="photo > 0 && 'is-done'" :style="photo === 0 && { width: videoProgress + '%' }"></i></span>
                        @endif
                        @foreach ($images as $position => $image)
                            @php($slideIndex = $position + ($videoUrl ? 1 : 0))
                            <span><i :class="photo === {{ $slideIndex }} ? (auto ? 'is-run' : 'is-done') : (photo > {{ $slideIndex }} ? 'is-done' : '')"></i></span>
                        @endforeach
                    </div>
                @endif

                <aside class="dc-rail">
                    <x-store.social-actions :product="$product" variant="feed"/>
                    <a href="{{ $product->storeUrl() }}" wire:navigate class="sa-btn" aria-label="Ver la ficha">
                        <x-heroicon-o-information-circle class="sa-icon-hero"/><span class="sa-count">Ficha</span>
                    </a>
                </aside>

                <div class="dc-info">
                    @if ($discount && $discount > 0)<span class="dc-badge">-{{ $discount }}%</span>@endif
                    @if ($product->brand)<p class="dc-brand">{{ $product->brand->name }}</p>@endif
                    <h2 class="dc-name"><a href="{{ $product->storeUrl() }}" wire:navigate>{{ $product->name }}</a></h2>
                    <p class="dc-price">
                        {{ \App\Support\Money::format($price) }}<x-store.price-note :product="$product"/>
                        @if ($compareAt)<s>{{ \App\Support\Money::format($compareAt) }}</s>@endif
                    </p>
                    <x-store.availability :available="$available" :immediate="$product->hasImmediateStock()" :quantity="$product->immediateStockQuantity()" :limited="$product->hasOnlyOwnStock()" compact/>
                    @include('store.themes.cards._actions', ['buyClass' => 'dc-buy', 'plusClass' => 'dc-plus', 'optionClass' => 'dc-buy', 'wrapClass' => 'dc-actions', 'plusLabel' => 'Sumar'])
                </div>
            </section>
        @empty
            <section class="dc-slide dc-empty">
                <p>Muy pronto verás aquí los productos. <a href="{{ route('store.catalog') }}" wire:navigate>Ir a la tienda</a></p>
            </section>
        @endforelse

        @if ($this->hasMore())
            <div class="dc-more" x-intersect.margin.300px="$wire.loadMore()" wire:loading.class="is-loading" aria-hidden="true">
                <span></span>
            </div>
        @endif
    </div>

    <div class="dc-hint" x-cloak x-show="hint" x-transition.opacity @click="go(1)">
        <x-heroicon-m-chevron-double-up class="size-6"/>
        <span>Desliza para ver más</span>
    </div>
</div>
