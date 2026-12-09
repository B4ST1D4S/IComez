<?php

namespace App\Domain\CatalogSync;

use App\Models\CatalogChange;
use App\Models\CatalogSourceCategory;
use App\Models\CatalogSourceItem;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Asigna la categoría de IComez a productos del proveedor en un solo paso (ADR-016):
 * - Ya importado → cambia la categoría del producto.
 * - Sin importar → lo importa en esa categoría.
 * - Si se pide recordar, la categoría del proveedor queda enlazada a esa categoría e
 *   importa sola lo nuevo en las próximas sincronizaciones.
 * Sus novedades quedan revisadas.
 */
class CategorizeCatalogItems
{
    public function __construct(private ImportCatalogItems $importer) {}

    /**
     * @param  iterable<CatalogSourceItem>  $items
     * @return array{imported: int, moved: int, remembered: list<string>}
     */
    public function handle(iterable $items, Category $category, User $user, bool $remember = false, bool $autoPublish = false): array
    {
        if (! $user->can('catalog_sync.manage')) {
            throw new CatalogSyncException('No tienes permiso para organizar productos de proveedores.');
        }

        return DB::transaction(function () use ($items, $category, $user, $remember, $autoPublish): array {
            $result = ['imported' => 0, 'moved' => 0, 'remembered' => []];
            $pending = [];

            foreach ($items as $item) {
                $item->loadMissing('offer.variant.product');
                $product = $item->offer?->variant->product;

                if ($product !== null) {
                    if ($product->category_id !== $category->id) {
                        $product->update(['category_id' => $category->id]);
                        $result['moved']++;
                    }
                } else {
                    $pending[] = $item;
                }

                if ($remember && ! in_array($item->external_category, $result['remembered'], true)) {
                    $mapping = CatalogSourceCategory::query()->where('catalog_source_id', $item->catalog_source_id)->where('external_name', $item->external_category)->first()
                        ?? new CatalogSourceCategory;
                    $mapping->forceFill(['catalog_source_id' => $item->catalog_source_id, 'external_name' => $item->external_category, 'category_id' => $category->id, 'import_enabled' => true, 'auto_publish' => $autoPublish])->save();
                    $result['remembered'][] = $item->external_category;
                }

                CatalogChange::query()->whereNull('reviewed_at')
                    ->where('catalog_source_id', $item->catalog_source_id)->where('external_id', $item->external_id)
                    ->update(['reviewed_at' => now(), 'reviewed_by' => $user->id]);
            }

            $result['imported'] = $pending === [] ? 0 : $this->importer->handle($pending, $category, $user);

            return $result;
        });
    }
}
