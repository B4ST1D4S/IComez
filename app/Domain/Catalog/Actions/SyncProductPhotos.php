<?php

namespace App\Domain\Catalog\Actions;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Support\Facades\DB;

/**
 * Guarda las fotos del producto desde la zona de fotos del formulario: el orden de la lista
 * es el orden en la tienda (la primera es la principal). Las fotos que siguen conservan su
 * texto alternativo y su variante; las quitadas se borran de la lista del producto.
 */
class SyncProductPhotos
{
    /**
     * @param  array<int|string, mixed>  $paths
     */
    public function handle(Product $product, array $paths): void
    {
        $paths = array_values(array_unique(array_filter(array_map(fn ($path) => is_string($path) ? trim($path) : '', $paths), fn (string $path) => $path !== '')));

        DB::transaction(function () use ($product, $paths): void {
            $product->images()->whereNotIn('path', $paths === [] ? [''] : $paths)->delete();
            $existing = $product->images()->get()->keyBy('path');

            foreach ($paths as $position => $path) {
                $image = $existing->get($path);

                if ($image instanceof ProductImage) {
                    if ($image->sort_order !== $position + 1) {
                        $image->update(['sort_order' => $position + 1]);
                    }

                    continue;
                }

                $product->images()->create(['path' => $path, 'sort_order' => $position + 1]);
            }
        });
    }
}
