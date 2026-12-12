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
    <span class="st-admin-cost ms-1.5 inline-flex items-center gap-0.5 rounded border border-dashed border-current px-1 align-middle text-[0.42em] leading-normal font-medium tracking-normal normal-case opacity-40 select-none"
          title="Costo del proveedor por unidad. Solo lo ven administradores." data-admin-cost>
        <x-heroicon-m-eye-slash class="size-[1.1em]"/>costo {{ \App\Support\Money::format($adminCost) }}
    </span>
@endif
