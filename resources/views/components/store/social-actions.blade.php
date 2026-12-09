@props(['product', 'variant' => 'card'])
@php
    /*
     * Botones sociales (ADR-020): me gusta, guardar y compartir. Diseño propio de IComez.
     * En tarjetas y ficha salen solo si el panel los encendió para el estilo activo; en
     * «Descubre» siempre (según los botones encendidos). Los comentarios llegan en la fase 2.
     */
    $social = app(\App\Support\SocialSettings::class);
    $visible = $variant === 'feed' || $social->showsFor(\App\Support\ActiveStoreTheme::get());
    $viewer = auth()->user();
    $shareUrl = $viewer instanceof \App\Models\User && $viewer->portal() === 'seller'
        ? app(\App\Domain\Sellers\SellerReferrals::class)->productLink($viewer, $product)
        : $product->storeUrl();
@endphp
@if ($visible && ($social->button('like') || $social->button('save') || $social->button('share')))
    <div {{ $attributes->class(['sa', 'sa-'.$variant]) }} x-data="{ id: {{ $product->id }} }" x-init="$store.social?.want(id)">
        @if ($social->button('like'))
            <button type="button" class="sa-btn sa-like" :class="$store.social?.get(id).like && 'is-on'"
                    @click.prevent.stop="$store.social.toggle(id, 'like')" :aria-pressed="$store.social?.get(id).like ? 'true' : 'false'" aria-label="Me gusta">
                <svg viewBox="0 0 24 24" class="sa-icon" aria-hidden="true"><path d="M12 20.5s-7.5-4.4-9.3-9.1C1.5 8.2 3.6 4.5 7.1 4.5c2 0 3.6 1.1 4.9 2.8 1.3-1.7 2.9-2.8 4.9-2.8 3.5 0 5.6 3.7 4.4 6.9-1.8 4.7-9.3 9.1-9.3 9.1Z"/></svg>
                <span class="sa-count" x-text="$store.social?.get(id).likes || ''"></span>
            </button>
        @endif
        @if ($social->button('save'))
            <button type="button" class="sa-btn sa-save" :class="$store.social?.get(id).save && 'is-on'"
                    @click.prevent.stop="$store.social.toggle(id, 'save')" :aria-pressed="$store.social?.get(id).save ? 'true' : 'false'" aria-label="Guardar para después">
                <svg viewBox="0 0 24 24" class="sa-icon" aria-hidden="true"><path d="M6.5 3.5h11a1 1 0 0 1 1 1v16l-6.5-4-6.5 4v-16a1 1 0 0 1 1-1Z"/></svg>
                @if (in_array($variant, ['feed', 'page'], true))<span class="sa-count" x-text="$store.social?.get(id).save ? 'Guardado' : 'Guardar'">Guardar</span>@endif
            </button>
        @endif
        @if ($social->button('share'))
            <button type="button" class="sa-btn sa-share" @click.prevent.stop="$store.social.share(@js($shareUrl), @js($product->name))" aria-label="Compartir">
                <svg viewBox="0 0 24 24" class="sa-icon" aria-hidden="true"><path d="M14 4.5 20.5 11 14 17.5v-4c-5 0-8 1.5-10.5 5 1-5.5 4-9.5 10.5-10v-4Z"/></svg>
                @if (in_array($variant, ['feed', 'page'], true))<span class="sa-count">Compartir</span>@endif
            </button>
        @endif
    </div>
@endif
