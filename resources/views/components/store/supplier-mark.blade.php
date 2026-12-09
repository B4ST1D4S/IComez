@props(['product'])
{{--
    Marca de agua con la abreviatura del proveedor (VTC_01) para reconocerlo a simple vista.
    Discreta, sin capturar clics y en una esquina libre de la foto (cada estilo la ubica en
    themes.css). Solo la abreviatura: nunca costos ni el nombre del proveedor.
--}}
@if ($code = $product->supplierShortCode())
    <span {{ $attributes->class('st-supplier-mark') }} title="Proveedor {{ $code }}">{{ $code }}</span>
@endif
