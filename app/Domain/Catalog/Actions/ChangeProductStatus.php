<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Pricing\VariantPricing;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;

/**
 * Único punto para cambiar el estado de un producto (máquina de estados, sección 9.1).
 * Publicar exige: margen definido, configuración de IVA, al menos una variante activa
 * con precio y oferta, y precio no inferior al mínimo salvo autorización.
 */
class ChangeProductStatus
{
    /** Permiso requerido por estado destino. */
    private const PERMISSIONS = [
        'approved' => 'products.approve',
        'rejected' => 'products.approve',
        'pending_review' => 'products.update',
        'published' => 'products.publish',
        'paused' => 'products.publish',
        'out_of_stock' => 'products.publish',
        'outdated' => 'products.publish',
        'archived' => 'products.delete',
    ];

    public function __construct(private VariantPricing $pricing) {}

    /** @param ?User $user null = automatización (ADR-018): sin excepciones de precio mínimo. */
    public function handle(Product $product, ProductStatus $target, ?User $user): Product
    {
        $current = $product->status;

        if ($user !== null && ! $user->can(self::PERMISSIONS[$target->value])) {
            throw new CatalogRuleException("No tienes permiso para pasar el producto a «{$target->getLabel()}».");
        }

        if (! $current->canTransitionTo($target)) {
            throw new CatalogRuleException("No se puede pasar de «{$current->getLabel()}» a «{$target->getLabel()}».");
        }

        if ($target === ProductStatus::Published) {
            $problems = $this->publishProblems($product, $user);

            if ($problems !== []) {
                throw new CatalogRuleException('El producto no se puede publicar:', $problems);
            }
        }

        $product->status = $target;

        if ($target === ProductStatus::Published && $product->published_at === null) {
            $product->published_at = now();
        }

        $product->save();

        activity()->performedOn($product)->causedBy($user)
            ->withProperties(['from' => $current->value, 'to' => $target->value, 'automatic' => $user === null])
            ->event('status_changed')
            ->log("Estado: {$current->getLabel()} → {$target->getLabel()}");

        return $product;
    }

    /**
     * Problemas que impiden publicar. Lista vacía = se puede publicar.
     *
     * @return list<string>
     */
    public function publishProblems(Product $product, ?User $user = null): array
    {
        $product->loadMissing(['organization', 'category.parent', 'variants.offers']);
        $problems = [];

        if ($product->category_id === null) {
            $problems[] = 'Asignar una categoría.';
        }

        $activeVariants = $product->variants->where('is_active', true);

        if ($activeVariants->isEmpty()) {
            $problems[] = 'Debe tener al menos una variante activa.';
        }

        foreach ($activeVariants as $variant) {
            $variant->setRelation('product', $product);
            $label = $variant->name ? "Variante «{$variant->name}»: " : '';

            foreach ($this->pricing->missingRequirements($variant) as $missing) {
                $problems[] = $label.$missing;
            }

            if ($variant->price === null) {
                $problems[] = $label.'Fijar el precio de venta.';

                continue;
            }

            $breakdown = $this->pricing->breakdown($variant);

            if ($breakdown !== null && $breakdown->isBelowMinimum($variant->price) && ! $user?->can('prices.below_minimum')) {
                $problems[] = $label.sprintf('El precio está por debajo del mínimo ($%s).', number_format($breakdown->minimumPrice, 0, ',', '.'));
            }
        }

        return array_values(array_unique($problems));
    }
}
