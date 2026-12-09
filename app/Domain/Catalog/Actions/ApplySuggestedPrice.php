<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Pricing\VariantPricing;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Aplica el precio sugerido (costo + gastos + ganancia + IVA + redondeo) a todas las
 * variantes activas del producto. El precio nunca cambia solo: lo aplica una persona
 * con este botón (ADR-012). Cada cambio queda en el historial de precios.
 */
class ApplySuggestedPrice
{
    public function __construct(private VariantPricing $pricing, private UpdateVariantPrice $updatePrice) {}

    /** @return int Variantes cuyo precio cambió. */
    public function handle(Product $product, User $user): int
    {
        if (! $user->can('prices.update')) {
            throw new CatalogRuleException('No tienes permiso para cambiar precios.');
        }

        return DB::transaction(function () use ($product, $user): int {
            $product->load(['variants.offers', 'organization', 'category.parent']);
            $changed = 0;

            foreach ($product->variants->where('is_active', true) as $variant) {
                $variant->setRelation('product', $product);
                $missing = $this->pricing->missingRequirements($variant);

                if ($missing !== []) {
                    throw new CatalogRuleException('No se puede calcular el precio sugerido:', $missing);
                }

                $suggested = (int) $this->pricing->breakdown($variant)?->minimumPrice;

                if ($variant->price !== $suggested) {
                    $this->updatePrice->handle($variant, $suggested, $user, 'Precio sugerido aplicado');
                    $changed++;
                }
            }

            return $changed;
        });
    }
}
