@props(['product', 'variant' => null])
@php
    /*
     * Nota junto al precio de venta: «c/u» deja claro que el precio es por unidad.
     * El costo del proveedor solo se calcula y se imprime para Administrador o
     * Super administrador (User::canSeeCostsInStore); el resto nunca lo recibe en el HTML.
     */
    $variant ??= $product->storePriceVariant();
    $adminCost = null;

    if ($variant !== null && (auth()->user()?->canSeeCostsInStore($product) ?? false)) {
        $offer = $variant->costOffer();
        $adminCost = $offer !== null && ! $offer->cost_pending ? $offer->unitCostWithoutTax() : null;
    }
@endphp
<span class="st-unit ms-0.5 align-baseline text-[0.5em] font-medium tracking-normal normal-case opacity-70">c/u</span>
@if ($adminCost !== null)
    <span class="st-admin-cost ms-1.5 inline-flex items-center gap-1 rounded-md border border-dashed border-current px-1.5 py-px align-middle text-[max(0.62em,12px)] leading-normal font-semibold tracking-normal normal-case opacity-80 select-none"
          title="Costo del proveedor por unidad. Solo lo ven administradores." data-admin-cost>
        <x-heroicon-m-eye-slash class="size-[1.05em]"/>costo {{ \App\Support\Money::format($adminCost) }}
    </span>
@endif
