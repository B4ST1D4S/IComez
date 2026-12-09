<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Pricing\VariantPricing;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\VariantPriceChange;
use Illuminate\Support\Facades\DB;

/**
 * Fija el precio publicado (IVA incluido) de una variante.
 * Reglas: el precio lo decide una persona; bajar del mínimo exige el permiso
 * "prices.below_minimum"; todo cambio queda en historial (sección 12.2).
 */
class UpdateVariantPrice
{
    public function __construct(private VariantPricing $pricing) {}

    /** @param ?User $user null = automatización (ADR-018): nunca puede quedar bajo el mínimo. */
    public function handle(ProductVariant $variant, ?int $newPrice, ?User $user, ?string $reason = null): ProductVariant
    {
        if ($user !== null && ! $user->can('prices.update')) {
            throw new CatalogRuleException('No tienes permiso para cambiar precios.');
        }

        if ($newPrice !== null && $newPrice <= 0) {
            throw new CatalogRuleException('El precio debe ser mayor que cero.');
        }

        $breakdown = $this->pricing->breakdown($variant);
        $belowMinimum = $newPrice !== null && $breakdown !== null && $breakdown->isBelowMinimum($newPrice);

        if ($belowMinimum && ! ($user?->can('prices.below_minimum') ?? false)) {
            throw new CatalogRuleException(sprintf(
                'El precio $%s está por debajo del mínimo $%s que garantiza el margen.',
                number_format($newPrice, 0, ',', '.'),
                number_format($breakdown->minimumPrice, 0, ',', '.'),
            ));
        }

        if ($belowMinimum && blank($reason)) {
            throw new CatalogRuleException('Indica el motivo para vender por debajo del precio mínimo.');
        }

        if ($variant->price === $newPrice) {
            return $variant;
        }

        return DB::transaction(function () use ($variant, $newPrice, $user, $reason, $breakdown, $belowMinimum) {
            VariantPriceChange::query()->create([
                'product_variant_id' => $variant->id,
                'old_price' => $variant->price,
                'new_price' => $newPrice,
                'minimum_price' => $breakdown?->minimumPrice,
                'below_minimum' => $belowMinimum,
                'reason' => $reason,
                'user_id' => $user?->id,
            ]);

            $variant->forceFill(['price' => $newPrice])->save();

            return $variant;
        });
    }
}
