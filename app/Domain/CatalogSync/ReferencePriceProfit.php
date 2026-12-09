<?php

namespace App\Domain\CatalogSync;

use App\Models\CatalogSource;
use App\Models\Product;
use App\Models\SupplierOffer;

/**
 * Precio desde el «Detal» del proveedor (opción del catálogo, ADR-010). Si el catálogo la
 * tiene activa, la ganancia fija del producto queda en (precio detal − costo) y su envío
 * incluido en la mensajería del catálogo. Así el motor de precios sugiere
 * «detal + mensajería + IVA» y la ganancia es lo que deja el detal.
 *
 * Solo ajusta lo que el sistema puso: si alguien cambió a mano la ganancia o el envío de un
 * producto, se respeta (salvo al «Aplicar a los productos del catálogo», que es explícito).
 */
class ReferencePriceProfit
{
    /**
     * Ajusta un producto según su oferta. $previous = valores antes del cambio (para saber si la
     * ganancia la había puesto el sistema). Devuelve true si cambió algo.
     *
     * @param  array{reference_price: ?int, cost: int}|null  $previous
     */
    public function apply(SupplierOffer $offer, CatalogSource $source, ?array $previous = null, bool $force = false): bool
    {
        if (! $source->use_reference_price || $offer->reference_price === null || $offer->reference_price <= $offer->cost) {
            return false;
        }

        $product = Product::query()->find($offer->variant->product_id);

        if ($product === null) {
            return false;
        }

        $profit = $offer->reference_price - $offer->cost;
        $previousProfit = $previous !== null && $previous['reference_price'] !== null ? $previous['reference_price'] - $previous['cost'] : null;
        $systemOwned = $product->margin_amount === null || $product->margin_amount === $previousProfit || $product->margin_amount === $profit;

        if ($force || ($systemOwned && $product->margin_percent === null)) {
            $product->margin_amount = $profit;
        }

        if ($force || $product->shipping_included === null) {
            $product->shipping_included = $source->shipping_per_unit;
        }

        if (! $product->isDirty()) {
            return false;
        }

        $product->save();

        return true;
    }

    /** «Aplicar a los productos del catálogo»: todos los productos vinculados, sobrescribiendo. */
    public function applyToSource(CatalogSource $source): int
    {
        $changed = 0;

        SupplierOffer::query()->with('variant:id,product_id')->where('catalog_source_id', $source->id)->each(function (SupplierOffer $offer) use ($source, &$changed): void {
            if ($this->apply($offer, $source, force: true)) {
                $changed++;
            }
        });

        return $changed;
    }
}
