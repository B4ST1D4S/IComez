<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Catalog\SlugGenerator;
use App\Enums\AvailabilityStatus;
use App\Enums\CostBasis;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\SupplierOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Carga manual rápida (ADR-006): producto + variante predeterminada + oferta del
 * proveedor + imágenes en una sola transacción. El producto queda "Aprobado"
 * (lo creó una persona) pero NO publicado: publicar es un paso aparte.
 */
class CreateQuickProduct
{
    public function __construct(private SlugGenerator $slugs) {}

    /**
     * @param  array{
     *     name: string,
     *     category_id?: ?int,
     *     brand_id?: ?int,
     *     short_description?: ?string,
     *     description?: ?string,
     *     margin_percent?: numeric-string|float|int|null,
     *     tax_rate?: numeric-string|float|int|null,
     *     supplier_id: int,
     *     supplier_reference?: ?string,
     *     cost: int,
     *     cost_tax_rate: numeric-string|float|int,
     *     cost_basis?: ?string,
     *     units_per_basis?: ?int,
     *     inbound_cost?: ?int,
     *     availability_status?: ?string,
     *     reported_quantity?: ?int,
     *     barcode?: ?string,
     *     images?: list<string>,
     * }  $data
     */
    public function handle(array $data, User $user): Product
    {
        if (! $user->can('products.create')) {
            throw new CatalogRuleException('No tienes permiso para crear productos.');
        }

        return DB::transaction(function () use ($data) {
            $product = new Product([
                'name' => trim($data['name']),
                'slug' => $this->slugs->forProduct($data['name']),
                'category_id' => $data['category_id'] ?? null,
                'brand_id' => $data['brand_id'] ?? null,
                'short_description' => $data['short_description'] ?? null,
                'description' => $data['description'] ?? null,
                'margin_percent' => $data['margin_percent'] ?? null,
                'tax_rate' => $data['tax_rate'] ?? null,
            ]);
            $product->status = ProductStatus::Approved;
            $product->save();

            $variant = ProductVariant::query()->create([
                'product_id' => $product->id,
                'sku' => $product->code,
                'barcode' => $data['barcode'] ?? null,
                'is_default' => true,
                'is_active' => true,
            ]);

            $offer = SupplierOffer::query()->create([
                'supplier_id' => $data['supplier_id'],
                'product_variant_id' => $variant->id,
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'supplier_product_name' => $data['name'],
                'cost' => $data['cost'],
                'cost_tax_rate' => $data['cost_tax_rate'],
                'cost_basis' => $data['cost_basis'] ?? CostBasis::Unit->value,
                'units_per_basis' => $data['units_per_basis'] ?? 1,
                'inbound_cost' => $data['inbound_cost'] ?? 0,
                'availability_status' => $data['availability_status'] ?? AvailabilityStatus::ReportedAvailable->value,
                'reported_quantity' => $data['reported_quantity'] ?? null,
                'availability_updated_at' => now(),
                'is_active' => true,
            ]);

            $variant->forceFill(['preferred_offer_id' => $offer->id])->save();

            foreach ($data['images'] ?? [] as $index => $path) {
                $image = new ProductImage(['path' => $path, 'alt' => $product->name, 'sort_order' => $index]);
                $image->product()->associate($product);
                $image->save();
            }

            return $product;
        });
    }
}
