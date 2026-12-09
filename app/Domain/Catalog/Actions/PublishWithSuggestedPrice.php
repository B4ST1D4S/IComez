<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Pricing\VariantPricing;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Publicación rápida de productos importados: a cada variante activa sin precio le pone
 * el precio mínimo sugerido (costo + margen + IVA + redondeo), aprueba si hace falta y
 * publica. Usa las acciones normales, así que respeta permisos, historial y reglas.
 */
class PublishWithSuggestedPrice
{
    public function __construct(
        private VariantPricing $pricing,
        private UpdateVariantPrice $updatePrice,
        private ChangeProductStatus $changeStatus,
    ) {}

    /** @param ?User $user null = publicación automática por categoría (ADR-018). */
    public function handle(Product $product, ?User $user, string $reason = 'Precio sugerido (publicación rápida)'): Product
    {
        return DB::transaction(function () use ($product, $user, $reason): Product {
            $product->load(['variants.offers', 'organization', 'category.parent']);

            foreach ($product->variants->where('is_active', true)->whereNull('price') as $variant) {
                $variant->setRelation('product', $product);
                $missing = $this->pricing->missingRequirements($variant);

                if ($missing !== []) {
                    throw new CatalogRuleException('No se puede calcular el precio:', $missing);
                }

                $this->updatePrice->handle($variant, $this->pricing->breakdown($variant)?->minimumPrice, $user, $reason);
            }

            if (in_array($product->status, [ProductStatus::Imported, ProductStatus::PendingReview], true)) {
                $this->changeStatus->handle($product, ProductStatus::Approved, $user);
            }

            if ($product->status !== ProductStatus::Published) {
                $this->changeStatus->handle($product->refresh(), ProductStatus::Published, $user);
            }

            return $product;
        });
    }
}
