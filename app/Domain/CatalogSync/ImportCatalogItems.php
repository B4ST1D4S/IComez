<?php

namespace App\Domain\CatalogSync;

use App\Enums\CatalogChangeType;
use App\Models\CatalogChange;
use App\Models\CatalogSourceItem;
use App\Models\Category;
use App\Models\SupplierOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Importa a mano productos sueltos del catálogo del proveedor (ADR-016), aunque su
 * categoría no esté elegida para importar. Crea la misma copia «Importado» que la
 * sincronización (sin precio ni publicar) en la categoría de IComez indicada.
 */
class ImportCatalogItems
{
    public function __construct(private CatalogSynchronizer $synchronizer) {}

    /**
     * @param  iterable<CatalogSourceItem>  $items
     * @return int Productos creados.
     */
    public function handle(iterable $items, ?Category $category, User $user): int
    {
        if (! $user->can('catalog_sync.manage')) {
            throw new CatalogSyncException('No tienes permiso para importar productos de proveedores.');
        }

        return DB::transaction(function () use ($items, $category, $user): int {
            $created = 0;

            foreach ($items as $item) {
                $item->loadMissing('source.supplier');

                if (! $item->source->isAuthorized()) {
                    throw new CatalogSyncException("El proveedor {$item->source->supplier->name} no tiene registrada la autorización para leer su catálogo.");
                }

                $alreadyLinked = $item->supplier_offer_id !== null || SupplierOffer::query()
                    ->where('catalog_source_id', $item->catalog_source_id)
                    ->where('supplier_reference', $item->external_id)
                    ->exists();

                if ($alreadyLinked) {
                    continue;
                }

                $external = new ExternalProduct(
                    $item->external_id, $item->name, $item->external_category, $item->unit_cost, $item->pack_info, $item->image_urls ?? [], true,
                    reportedQuantity: $item->reported_quantity,
                    referencePrice: $item->reference_price,
                    description: $item->description,
                );
                $offer = $this->synchronizer->createProduct($item->source, $external, $category?->id);
                $item->forceFill(['supplier_offer_id' => $offer->id])->save();

                CatalogChange::query()->create([
                    'catalog_source_id' => $item->catalog_source_id,
                    'supplier_offer_id' => $offer->id,
                    'product_id' => $offer->variant->product_id,
                    'type' => CatalogChangeType::Created,
                    'external_id' => $item->external_id,
                    'external_name' => $item->name,
                    'external_category' => $item->external_category,
                    'new_cost' => $item->unit_cost,
                    'reviewed_at' => now(),
                    'reviewed_by' => $user->id,
                ]);
                $created++;
            }

            return $created;
        });
    }
}
