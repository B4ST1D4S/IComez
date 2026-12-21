@php
    /** @var \App\Models\Order $order */
    $order = $getRecord();
    $canSeeCosts = auth()->user()?->can('offers.view_costs') ?? false;
    $cop = fn (?int $value) => $value === null ? '—' : '$'.number_format($value, 0, ',', '.');
@endphp
{{-- Productos del pedido con su foto (D-56): miniatura y la grande al pasar el cursor. --}}
<div class="icz-oitems">
    <style>
        .icz-oitems { display: flex; flex-direction: column; gap: .5rem; }
        .icz-oitem { display: flex; align-items: center; gap: .85rem; padding: .7rem .85rem; border-radius: .75rem; border: 1px solid rgb(0 0 0 / .07); }
        .dark .icz-oitem { border-color: rgb(255 255 255 / .1); }
        .icz-oitem-main { flex: 1; min-width: 0; }
        .icz-oitem-name { font-size: .875rem; font-weight: 500; line-height: 1.3; }
        .icz-oitem-meta { margin-top: .15rem; font-size: .8rem; color: var(--gray-500); }
        .icz-oitem-side { text-align: right; flex: none; }
        .icz-oitem-total { font-size: .875rem; font-weight: 600; }
        .icz-oitem-price { margin-top: .15rem; font-size: .8rem; color: var(--gray-500); white-space: nowrap; }
        @media (max-width: 639px) { .icz-oitem { align-items: flex-start; } .icz-oitem-price { white-space: normal; } }
    </style>
    @foreach ($order->items as $item)
        <div class="icz-oitem" data-order-item>
            <x-product-thumb :product="$item->product" :alt="$item->displayName()" :size="56"/>
            <div class="icz-oitem-main">
                <p class="icz-oitem-name">{{ $item->displayName() }}</p>
                <p class="icz-oitem-meta">{{ collect([$item->supplierShortCode(), $item->sku, $item->fulfillment_source->getLabel()])->filter()->implode(' · ') }}</p>
            </div>
            <div class="icz-oitem-side">
                <p class="icz-oitem-total">{{ $cop($item->line_total) }}</p>
                <p class="icz-oitem-price">{{ $item->quantity }} × {{ $cop($item->unit_price) }}@if ($canSeeCosts && $item->unit_cost !== null) · costo {{ $cop($item->unit_cost) }}@endif</p>
            </div>
        </div>
    @endforeach
</div>
