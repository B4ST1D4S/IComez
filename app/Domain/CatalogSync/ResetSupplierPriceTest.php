<?php

namespace App\Domain\CatalogSync;

use Illuminate\Support\Facades\DB;

/**
 * Deshace las pruebas de «Pedir costos al proveedor» de un proveedor: borra sus enlaces
 * de precios y lo que registró en la hoja (costos, precio sugerido, disponible, cantidad),
 * su historial de costos y las novedades «Actualizado por el proveedor». Las ofertas
 * quedan con el costo en 0 y «costo pendiente», como recién importadas.
 *
 * - No toca productos publicados. Si una prueba alcanzó a ponerle precio a un producto
 *   sin publicar, ese precio se quita (no puede quedar un precio calculado con un costo
 *   que ya no existe).
 * - Trabaja con consultas directas (sin organización activa) para poder correr desde una
 *   migración o un comando.
 */
class ResetSupplierPriceTest
{
    /**
     * @return array{links: int, offers: int, cost_changes: int, catalog_changes: int, bell_notices: int, prices_cleared: int, published_kept: int}
     */
    public function handle(int $supplierId): array
    {
        return DB::transaction(function () use ($supplierId): array {
            $offerIds = DB::table('supplier_offers')->where('supplier_id', $supplierId)->pluck('id')->all();
            // Solo variantes que no tienen ofertas de otros proveedores: su precio no puede venir de otro costo.
            $variantIds = DB::table('supplier_offers')->where('supplier_id', $supplierId)
                ->whereNotIn('product_variant_id', DB::table('supplier_offers')->where('supplier_id', '!=', $supplierId)->select('product_variant_id'))
                ->distinct()->pluck('product_variant_id')->all();
            $supplierName = (string) DB::table('suppliers')->where('id', $supplierId)->value('name');

            $links = DB::table('supplier_price_links')->where('supplier_id', $supplierId)->delete();
            $costChanges = $offerIds === [] ? 0 : DB::table('offer_cost_changes')->whereIn('supplier_offer_id', $offerIds)->delete();
            $catalogChanges = $offerIds === [] ? 0 : DB::table('catalog_changes')->whereIn('supplier_offer_id', $offerIds)->where('type', 'supplier_update')->delete();

            // Avisos de la campana «… registró precios» de estas pruebas.
            $noticeIds = DB::table('notifications')->where('type', 'App\\Notifications\\SupplierPricesSaved')->get(['id', 'data'])
                ->filter(fn (object $notice) => $supplierName !== '' && (json_decode((string) $notice->data, true)['title'] ?? null) === $supplierName.' registró precios')
                ->pluck('id')->all();
            $bellNotices = $noticeIds === [] ? 0 : DB::table('notifications')->whereIn('id', $noticeIds)->delete();

            $offers = DB::table('supplier_offers')->where('supplier_id', $supplierId)->update([
                'cost' => 0,
                'cost_pending' => true,
                'reference_price' => null,
                'reported_quantity' => null,
                'supplier_available' => null,
                'supplier_updated_at' => null,
                'updated_at' => now(),
            ]);

            $unpublished = DB::table('product_variants')->whereIn('product_variants.id', $variantIds)
                ->join('products', 'products.id', '=', 'product_variants.product_id')
                ->where('products.status', '!=', 'published')
                ->whereNotNull('product_variants.price')
                ->pluck('product_variants.id')->all();

            $pricesCleared = $unpublished === [] ? 0 : DB::table('product_variants')->whereIn('id', $unpublished)
                ->update(['price' => null, 'compare_at_price' => null, 'updated_at' => now()]);

            $publishedKept = DB::table('product_variants')->whereIn('product_variants.id', $variantIds)
                ->join('products', 'products.id', '=', 'product_variants.product_id')
                ->where('products.status', 'published')->count();

            return [
                'links' => $links,
                'offers' => $offers,
                'cost_changes' => $costChanges,
                'catalog_changes' => $catalogChanges,
                'bell_notices' => $bellNotices,
                'prices_cleared' => $pricesCleared,
                'published_kept' => $publishedKept,
            ];
        });
    }
}
