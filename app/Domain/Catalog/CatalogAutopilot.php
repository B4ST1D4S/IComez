<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Actions\ChangeProductStatus;
use App\Domain\Catalog\Actions\PublishWithSuggestedPrice;
use App\Domain\Catalog\Actions\UpdateVariantPrice;
use App\Domain\Pricing\InvalidPricingException;
use App\Domain\Pricing\VariantPricing;
use App\Enums\AvailabilityStatus;
use App\Enums\CatalogChangeType;
use App\Enums\ProductStatus;
use App\Models\CatalogChange;
use App\Models\CatalogSyncRun;
use App\Models\Organization;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Piloto automático del catálogo (ADR-018). Corre después de cada sincronización y cada
 * 15 minutos; cada regla se puede apagar en Configuración comercial.
 * - Publica lo importado de categorías del proveedor con «Publicar solo» cuando ya tiene
 *   foto, categoría y precio calculable.
 * - Si sube el costo y el precio queda bajo el mínimo, sube el precio al sugerido (nunca
 *   lo baja solo).
 * - Marca «Agotado» lo que el proveedor deja de publicar (sin stock propio ni otra oferta)
 *   y lo reactiva cuando vuelve, solo si lo agotó el piloto.
 * Todo queda en el historial como «automático». Disponibilidad del catálogo ≠ existencia:
 * los pedidos se siguen confirmando con el proveedor (SupplierConfirmations).
 */
class CatalogAutopilot
{
    public const REASON_PUBLISH = 'Automático: publicación por categoría';

    public const REASON_REPRICE = 'Automático: subió el costo del proveedor';

    public function __construct(
        private VariantPricing $pricing,
        private UpdateVariantPrice $updatePrice,
        private ChangeProductStatus $changeStatus,
        private PublishWithSuggestedPrice $publisher,
    ) {}

    /**
     * @return array{repriced: int, paused: int, resumed: int, published: int}
     */
    public function afterSync(CatalogSyncRun $run): array
    {
        $organization = Organization::query()->findOrFail($run->organization_id);
        $changes = CatalogChange::query()->where('catalog_sync_run_id', $run->id)->whereNotNull('product_id')
            ->whereIn('type', [CatalogChangeType::CostUp->value, CatalogChangeType::OutOfStock->value, CatalogChangeType::BackInStock->value])
            ->get();

        $result = ['repriced' => 0, 'paused' => 0, 'resumed' => 0, 'published' => 0];

        foreach ($changes as $change) {
            $product = Product::query()->with(['variants.offers', 'organization', 'category.parent'])->find($change->product_id);

            if ($product === null) {
                continue;
            }

            $outcome = match ($change->type) {
                CatalogChangeType::CostUp => $organization->auto_reprice_on_cost_increase && $this->repriceIfBelowMinimum($product) ? 'repriced' : null,
                CatalogChangeType::OutOfStock => $organization->auto_pause_out_of_stock && $this->pauseIfUnavailable($product) ? 'paused' : null,
                CatalogChangeType::BackInStock => $this->resumeIfAutoPaused($product) ? 'resumed' : null,
                default => null,
            };

            if ($outcome !== null) {
                $result[$outcome]++;
                // Ya lo resolvió el piloto: no queda como pendiente para una persona.
                $change->forceFill(['reviewed_at' => now()])->save();
            }
        }

        $result['published'] = $this->publishReady();

        return $result;
    }

    /** Publica lo importado de categorías con «Publicar solo». @return int Publicados. */
    public function publishReady(int $limit = 200): int
    {
        $published = 0;

        $candidates = Product::query()
            ->where('status', ProductStatus::Imported->value)
            ->whereNotNull('category_id')
            ->whereHas('images')
            ->whereHas('variants.offers', fn (Builder $offer) => $offer->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('catalog_source_items')
                ->join('catalog_source_categories', function ($join): void {
                    $join->on('catalog_source_categories.catalog_source_id', '=', 'catalog_source_items.catalog_source_id')
                        ->on('catalog_source_categories.external_name', '=', 'catalog_source_items.external_category');
                })
                ->whereColumn('catalog_source_items.supplier_offer_id', 'supplier_offers.id')
                ->where('catalog_source_categories.auto_publish', true)))
            ->limit($limit)
            ->get();

        foreach ($candidates as $product) {
            try {
                $this->publisher->handle($product, null, self::REASON_PUBLISH);
                $published++;
            } catch (CatalogRuleException|InvalidPricingException) {
                // Le falta algo (ganancia, IVA…): queda en «Importados por revisar».
            }
        }

        return $published;
    }

    private function repriceIfBelowMinimum(Product $product): bool
    {
        $changed = false;

        DB::transaction(function () use ($product, &$changed): void {
            foreach ($product->variants->where('is_active', true)->whereNotNull('price') as $variant) {
                // En promoción el precio está bajo el mínimo a propósito (ADR-021); al terminar
                // vuelve al precio normal, o al mínimo si el costo subió.
                if ($variant->hasActivePromotion()) {
                    continue;
                }

                $variant->setRelation('product', $product);

                try {
                    $breakdown = $this->pricing->breakdown($variant);
                } catch (InvalidPricingException) {
                    continue;
                }

                if ($breakdown !== null && $variant->price !== null && $breakdown->isBelowMinimum($variant->price)) {
                    $this->updatePrice->handle($variant, $breakdown->minimumPrice, null, self::REASON_REPRICE);
                    $changed = true;
                }
            }
        });

        return $changed;
    }

    private function pauseIfUnavailable(Product $product): bool
    {
        if ($product->status !== ProductStatus::Published) {
            return false;
        }

        foreach ($product->variants->where('is_active', true) as $variant) {
            $hasOffer = $variant->offers->contains(fn ($offer) => $offer->is_active && $offer->availability_status !== AvailabilityStatus::OutOfStock);

            if ($hasOffer || $variant->availableOwnStock() > 0) {
                return false;
            }
        }

        $this->changeStatus->handle($product, ProductStatus::OutOfStock, null);
        $product->forceFill(['auto_paused_at' => now()])->save();

        return true;
    }

    private function resumeIfAutoPaused(Product $product): bool
    {
        if ($product->status !== ProductStatus::OutOfStock || $product->auto_paused_at === null) {
            return false;
        }

        try {
            $this->changeStatus->handle($product, ProductStatus::Published, null);
        } catch (CatalogRuleException) {
            return false;
        }

        $product->forceFill(['auto_paused_at' => null])->save();

        return true;
    }
}
