@php
    /** @var \App\Models\Order $order */
    $order = $getRecord();
    $items = $order->items;
@endphp
{{-- Fotos de los productos del pedido en la lista (D-56): hasta 3 y «+N»; la grande al pasar el cursor. --}}
<div style="display:flex;align-items:center;gap:4px;padding:6px 12px">
    @foreach ($items->take(3) as $item)
        <x-product-thumb :product="$item->product" :alt="$item->displayName()" :size="40"/>
    @endforeach
    @if ($items->count() > 3)
        <span style="font-size:.75rem;font-weight:600;color:var(--gray-500)">+{{ $items->count() - 3 }}</span>
    @endif
</div>
