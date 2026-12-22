<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Enums\AvailabilityStatus;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\SupplierOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Agotado a mano (D-58). Algunos proveedores tardan en actualizar su catálogo: el equipo
 * marca el producto como agotado para que siga visible en la tienda pero no se pueda
 * pedir, y lo quita cuando vuelve a haber. Marcado a mano, la sincronización no lo
 * vuelve a publicar sola (solo lo hace con lo que ella misma agotó).
 */
class ToggleProductSoldOut
{
    public function __construct(private ChangeProductStatus $changeStatus) {}

    /** Se ve «Agotado» en la tienda: por estado del producto o porque ninguna variante se puede vender. */
    public function isSoldOut(Product $product): bool
    {
        return $product->status === ProductStatus::OutOfStock
            || ($product->status === ProductStatus::Published && ! $product->isAvailableInStore());
    }

    public function markSoldOut(Product $product, User $user): Product
    {
        if ($product->status !== ProductStatus::Published) {
            throw new CatalogRuleException('Solo un producto publicado se puede marcar como agotado.');
        }

        return DB::transaction(function () use ($product, $user): Product {
            $this->changeStatus->handle($product, ProductStatus::OutOfStock, $user);
            $product->forceFill(['auto_paused_at' => null])->save();

            return $product;
        });
    }

    /**
     * Vuelve a ofrecerlo: lo publica y, si el proveedor lo tenía agotado, lo deja como
     * disponible reportado. Si la próxima sincronización no lo encuentra, lo volverá a agotar.
     */
    public function markAvailable(Product $product, User $user): Product
    {
        if (! $user->can('products.publish')) {
            throw new CatalogRuleException('No tienes permiso para quitar el agotado.');
        }

        if (! $this->isSoldOut($product)) {
            throw new CatalogRuleException('El producto no está agotado.');
        }

        $product->loadMissing('variants.offers');
        $supplierSoldOut = $product->variants->where('is_active', true)
            ->flatMap(fn ($variant) => $variant->offers)
            ->filter(fn (SupplierOffer $offer) => $offer->is_active && ! $offer->availability_status->allowsSelling());
        $hasSellableOffer = $product->variants->where('is_active', true)
            ->contains(fn ($variant) => $variant->availableOwnStock() > 0 || $variant->offers->contains(fn (SupplierOffer $offer) => $offer->is_active && $offer->availability_status->allowsSelling()));

        if (! $hasSellableOffer && $supplierSoldOut->isNotEmpty() && ! $user->can('offers.manage')) {
            throw new CatalogRuleException('El proveedor lo tiene agotado: solo quien maneja ofertas de proveedores puede volver a activarlo.');
        }

        return DB::transaction(function () use ($product, $user, $hasSellableOffer, $supplierSoldOut): Product {
            if (! $hasSellableOffer) {
                $supplierSoldOut->each(fn (SupplierOffer $offer) => $offer->forceFill([
                    'availability_status' => AvailabilityStatus::ReportedAvailable,
                    'availability_updated_at' => now(),
                ])->save());
            }

            if ($product->status === ProductStatus::OutOfStock) {
                $this->changeStatus->handle($product->unsetRelation('variants'), ProductStatus::Published, $user);
            }

            $product->forceFill(['auto_paused_at' => null])->save();

            activity()->performedOn($product)->causedBy($user)->event('sold_out_removed')->log('Agotado quitado a mano');

            return $product->unsetRelation('variants');
        });
    }
}
