{{--
    Botones de compra compartidos por las tarjetas de los temas (ADR-019): exactamente la misma
    lógica de la tarjeta original («Lo quiero» abre el pedido; «+» lo suma sin interrumpir).
    Parámetros: $buyClass, $plusClass, $optionClass, $buyLabel (opcional), $plusLabel (opcional).
--}}
@if ($available)
    @if ($sellableVariants->count() === 1)
        <div class="relative z-10 flex gap-2 {{ $wrapClass ?? '' }}">
            <button type="button" x-data x-on:click="Livewire.dispatch('cart-add', { variantId: {{ $sellableVariants->first()->id }}, buy: true })"
                    class="{{ $buyClass }}" aria-label="Lo quiero: pedir {{ $product->name }}">
                <x-heroicon-m-bolt class="size-4"/> {{ $buyLabel ?? 'Lo quiero' }}
            </button>
            <button type="button" x-data x-on:click="Livewire.dispatch('cart-add', { variantId: {{ $sellableVariants->first()->id }} })"
                    class="{{ $plusClass }}" aria-label="Sumar {{ $product->name }} al pedido" title="Sumar al pedido">
                <x-heroicon-m-plus class="size-4"/>@isset($plusLabel)<span>{{ $plusLabel }}</span>@endisset
            </button>
        </div>
    @else
        <a href="{{ $product->storeUrl() }}" wire:navigate class="relative z-10 {{ $optionClass }}">Elegir opción</a>
    @endif
@endif
