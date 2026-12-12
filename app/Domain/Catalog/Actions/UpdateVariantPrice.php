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

        return $this->record($variant, $newPrice, $user, $reason, $breakdown?->minimumPrice, $belowMinimum);
    }

    /**
     * Precio de promoción: puede quedar bajo el mínimo (es un descuento decidido), pero
     * nunca bajo el precio de equilibrio (vender con pérdida). Quien la pone necesita
     * «prices.update» y «prices.below_minimum»; null = la promoción programada que arranca sola.
     */
    public function promotional(ProductVariant $variant, int $newPrice, ?User $user, string $reason): ProductVariant
    {
        if ($user !== null && (! $user->can('prices.update') || ! $user->can('prices.below_minimum'))) {
            throw new CatalogRuleException('No tienes permiso para poner promociones (cambiar precios y vender bajo el mínimo).');
        }

        if ($newPrice <= 0) {
            throw new CatalogRuleException('El precio debe ser mayor que cero.');
        }

        $breakdown = $this->pricing->breakdown($variant);

        if ($breakdown !== null && $newPrice < $breakdown->breakEvenPrice()) {
            throw new CatalogRuleException(sprintf(
                'El precio de promoción $%s queda por debajo del costo ($%s).',
                number_format($newPrice, 0, ',', '.'),
                number_format($breakdown->breakEvenPrice(), 0, ',', '.'),
            ));
        }

        return $this->record($variant, $newPrice, $user, $reason, $breakdown?->minimumPrice, $breakdown !== null && $breakdown->isBelowMinimum($newPrice));
    }

    private function record(ProductVariant $variant, ?int $newPrice, ?User $user, ?string $reason, ?int $minimumPrice, bool $belowMinimum): ProductVariant
    {
        if ($variant->price === $newPrice) {
            return $variant;
        }

        return DB::transaction(function () use ($variant, $newPrice, $user, $reason, $minimumPrice, $belowMinimum) {
            VariantPriceChange::query()->create([
                'product_variant_id' => $variant->id,
                'old_price' => $variant->price,
                'new_price' => $newPrice,
                'minimum_price' => $minimumPrice,
                'below_minimum' => $belowMinimum,
                'reason' => $reason,
                'user_id' => $user?->id,
            ]);

            $variant->forceFill(['price' => $newPrice])->save();

            return $variant;
        });
    }
}
