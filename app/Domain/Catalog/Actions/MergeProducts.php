<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Une productos repetidos en uno solo (D-35). El cliente ve un único producto y por dentro
 * quedan las ofertas de todos los proveedores; se compra según su prioridad (costOffer).
 *
 * Del repetido pasan al que queda: ofertas de proveedor, fotos, «me gusta» y guardados,
 * visitas, novedades del catálogo y la estadística de ventas. Las variantes con el mismo
 * nombre se juntan; las demás se mueven completas. El repetido queda archivado (no se
 * borra: conserva el historial de pedidos) y su enlace redirige al que quedó.
 */
class MergeProducts
{
    public function __construct(private ChangeProductStatus $changeStatus) {}

    /**
     * @param  iterable<Product>  $duplicates
     * @return array{products: int, offers: int, images: int}
     */
    public function handle(Product $target, iterable $duplicates, User $user): array
    {
        if (! $user->can('products.update') || ! $user->can('products.delete')) {
            throw new CatalogRuleException('No tienes permiso para unir productos.');
        }

        if ($target->merged_into_id !== null || $target->status === ProductStatus::Archived) {
            throw new CatalogRuleException('El producto que queda no puede estar archivado ni unido a otro.');
        }

        $duplicates = collect($duplicates)->reject(fn (Product $product) => $product->is($target))->values();

        if ($duplicates->isEmpty()) {
            throw new CatalogRuleException('Elige al menos un producto repetido para unir.');
        }

        return DB::transaction(function () use ($target, $duplicates, $user): array {
            $totals = ['products' => 0, 'offers' => 0, 'images' => 0];
            $target = Product::query()->lockForUpdate()->with('variants')->findOrFail($target->id);

            foreach ($duplicates as $duplicate) {
                $duplicate = Product::query()->lockForUpdate()->with('variants')->findOrFail($duplicate->id);

                if ($duplicate->merged_into_id !== null) {
                    continue;
                }

                $totals['offers'] += $this->moveVariants($duplicate, $target);
                $totals['images'] += $this->moveRelated($duplicate, $target);
                $this->completeTarget($target, $duplicate);

                if ($duplicate->status !== ProductStatus::Archived) {
                    $this->changeStatus->handle($duplicate, ProductStatus::Archived, $user);
                }

                $duplicate->forceFill(['merged_into_id' => $target->id, 'is_featured' => false])->save();

                activity()->performedOn($target)->causedBy($user)
                    ->withProperties(['merged_product_id' => $duplicate->id, 'merged_code' => $duplicate->code])
                    ->event('merged')
                    ->log("Se unió el producto repetido «{$duplicate->name}» ({$duplicate->code})");

                $totals['products']++;
                $target->load('variants');
            }

            return $totals;
        });
    }

    /** Pasa las ofertas (o la variante completa si el que queda no la tiene). Devuelve ofertas movidas. */
    private function moveVariants(Product $duplicate, Product $target): int
    {
        $moved = 0;

        foreach ($duplicate->variants as $variant) {
            $match = $this->matchingVariant($variant, $target);

            if ($match === null) {
                $moved += $variant->offers()->count();
                $variant->forceFill(['product_id' => $target->id, 'is_default' => false])->save();

                continue;
            }

            $hasInventory = $variant->own_stock > 0 || $variant->reserved_stock > 0 || $variant->lots()->exists();

            if ($hasInventory) {
                throw new CatalogRuleException("«{$duplicate->name}» ({$duplicate->code}) tiene inventario propio. Pásalo al producto que queda antes de unirlos.");
            }

            $moved += DB::table('supplier_offers')->where('product_variant_id', $variant->id)->update(['product_variant_id' => $match->id, 'updated_at' => now()]);
            DB::table('product_images')->where('product_variant_id', $variant->id)->update(['product_variant_id' => $match->id]);
            $variant->forceFill(['preferred_offer_id' => null, 'is_active' => false])->save();
        }

        return $moved;
    }

    private function matchingVariant(ProductVariant $variant, Product $target): ?ProductVariant
    {
        if ($variant->is_default) {
            return $target->variants->firstWhere('is_default', true);
        }

        $name = mb_strtolower(trim((string) $variant->name));

        return $name === '' ? null : $target->variants->first(fn (ProductVariant $candidate) => mb_strtolower(trim((string) $candidate->name)) === $name);
    }

    /** Fotos, reacciones, visitas, novedades, ventas y secciones de la tienda. Devuelve fotos movidas. */
    private function moveRelated(Product $duplicate, Product $target): int
    {
        $lastSort = (int) DB::table('product_images')->where('product_id', $target->id)->max('sort_order');
        $images = DB::table('product_images')->where('product_id', $duplicate->id)
            ->update(['product_id' => $target->id, 'sort_order' => DB::raw('sort_order + '.($lastSort + 1))]);

        // Un mismo cliente que dio «me gusta» a los dos conserva uno solo.
        DB::table('product_reactions as r')->where('r.product_id', $duplicate->id)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('product_reactions as t')
                ->where('t.product_id', $target->id)->whereColumn('t.kind', 'r.kind')->whereColumn('t.owner_key', 'r.owner_key'))
            ->delete();
        DB::table('product_reactions')->where('product_id', $duplicate->id)->update(['product_id' => $target->id]);

        foreach (['store_visits', 'catalog_changes', 'order_items'] as $table) {
            DB::table($table)->where('product_id', $duplicate->id)->update(['product_id' => $target->id]);
        }

        StoreSection::query()->whereJsonContains('product_ids', $duplicate->id)->each(function (StoreSection $section) use ($duplicate, $target): void {
            $ids = collect($section->product_ids ?? [])->map(fn ($id) => (int) $id === $duplicate->id ? $target->id : (int) $id)->unique()->values()->all();
            $section->forceFill(['product_ids' => $ids])->save();
        });

        return $images;
    }

    /** Lo que le falte al que queda (referencia, descripciones) se toma del repetido. */
    private function completeTarget(Product $target, Product $duplicate): void
    {
        foreach (['reference', 'short_description', 'description', 'video_path'] as $field) {
            if (blank($target->{$field}) && filled($duplicate->{$field})) {
                $target->{$field} = $duplicate->{$field};
            }
        }

        if ($target->isDirty()) {
            $target->save();
        }
    }
}
