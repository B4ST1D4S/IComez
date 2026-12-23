@props(['product' => null, 'available' => null])
{{-- Etiqueta «Agotado» común a todos los estilos de la tienda (D-65): se ve pero no se puede pedir. --}}
@if (! ($available ?? $product?->isAvailableInStore() ?? true))
    <span {{ $attributes->class('st-soldout') }} data-sold-out>Agotado</span>
@endif
