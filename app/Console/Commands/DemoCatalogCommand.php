<?php

namespace App\Console\Commands;

use App\Domain\Pricing\VariantPricing;
use App\Enums\AvailabilityStatus;
use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Support\CurrentOrganization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Catálogo de demostración para ver la tienda en local. Todo queda ligado al proveedor
 * «[DEMO] Proveedor de demostración» y se borra con --remove. Nunca corre en producción.
 */
class DemoCatalogCommand extends Command
{
    protected $signature = 'icomez:demo-catalog {--remove : Elimina el catálogo de demostración}';

    protected $description = 'Crea (o elimina) productos de demostración para previsualizar la tienda';

    private const SUPPLIER_NAME = '[DEMO] Proveedor de demostración';

    /** @var list<array{name: string, brand: string, category: string, cost: int, featured?: bool, stock?: int, promo?: bool, short: string, variants?: list<string>}> */
    private const PRODUCTS = [
        ['name' => 'Audífonos inalámbricos Pulse ANC', 'brand' => 'Auralis', 'category' => 'tecnologia', 'cost' => 95_000, 'featured' => true, 'promo' => true, 'short' => 'Cancelación activa de ruido, 40 horas de batería y carga rápida USB-C.'],
        ['name' => 'Reloj inteligente Kinetic Fit 2', 'brand' => 'Kinetic', 'category' => 'tecnologia', 'cost' => 120_000, 'featured' => true, 'short' => 'Pantalla AMOLED, ritmo cardiaco, oxígeno en sangre y 100 modos deportivos.', 'variants' => ['Negro', 'Plata', 'Rosa']],
        ['name' => 'Parlante portátil Voltix Boom', 'brand' => 'Voltix', 'category' => 'tecnologia', 'cost' => 78_000, 'featured' => true, 'stock' => 5, 'short' => 'Sonido 360°, resistente al agua IPX7 y 12 horas de fiesta.'],
        ['name' => 'Cargador rápido GaN 65 W', 'brand' => 'Voltix', 'category' => 'tecnologia', 'cost' => 52_000, 'short' => 'Carga portátil, celular y tablet a la vez con tres puertos.'],
        ['name' => 'Power bank Lumo 20.000 mAh', 'brand' => 'Lumo', 'category' => 'tecnologia', 'cost' => 64_000, 'stock' => 8, 'short' => 'Dos cargas completas para tu celular, con pantalla de nivel.'],
        ['name' => 'Teclado mecánico compacto Kinetic K68', 'brand' => 'Kinetic', 'category' => 'tecnologia', 'cost' => 135_000, 'featured' => true, 'promo' => true, 'short' => 'Switches intercambiables, retroiluminación RGB y conexión triple.'],
        ['name' => 'Mouse ergonómico silencioso', 'brand' => 'Lumo', 'category' => 'tecnologia', 'cost' => 38_000, 'short' => 'Clic silencioso, batería recargable y diseño vertical.'],
        ['name' => 'Cámara de seguridad Wi-Fi 2K', 'brand' => 'Voltix', 'category' => 'tecnologia', 'cost' => 89_000, 'short' => 'Visión nocturna a color, detección de personas y audio bidireccional.'],
        ['name' => 'Freidora de aire digital 5 L', 'brand' => 'Lumo', 'category' => 'hogar-y-cocina', 'cost' => 165_000, 'featured' => true, 'short' => 'Cocina sin aceite con 8 programas y ventana de visualización.'],
        ['name' => 'Licuadora personal recargable', 'brand' => 'Lumo', 'category' => 'hogar-y-cocina', 'cost' => 46_000, 'short' => 'Batidos donde estés, con carga USB y vaso de 600 ml.'],
        ['name' => 'Banda elástica de resistencia (set x5)', 'brand' => 'Kinetic', 'category' => 'deportes-y-entretenimiento', 'cost' => 32_000, 'short' => 'Cinco niveles de resistencia para entrenar en casa.'],
        ['name' => 'Lámpara LED de escritorio inteligente', 'brand' => 'Lumo', 'category' => 'oficina-y-papeleria', 'cost' => 72_000, 'promo' => true, 'short' => 'Luz regulable, cargador inalámbrico integrado y control táctil.'],
    ];

    public function handle(VariantPricing $pricing): int
    {
        if (app()->isProduction()) {
            $this->error('El catálogo de demostración no se usa en producción.');

            return self::FAILURE;
        }

        $organization = Organization::query()->where('slug', config('icomez.storefront_organization'))->firstOrFail();
        app(CurrentOrganization::class)->set($organization);

        if ($this->option('remove')) {
            $this->remove();

            return self::SUCCESS;
        }

        if (! $organization->hasTaxConfiguration()) {
            $this->error('Primero define en Configuración comercial si IComez es responsable de IVA.');

            return self::FAILURE;
        }

        if (Supplier::query()->where('name', self::SUPPLIER_NAME)->exists()) {
            $this->warn('El catálogo de demostración ya existe. Usa --remove para borrarlo.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($pricing): void {
            $supplier = Supplier::query()->create(['name' => self::SUPPLIER_NAME, 'city' => 'Cali', 'notes' => 'Datos ficticios para previsualizar la tienda.']);

            foreach (self::PRODUCTS as $data) {
                $category = Category::query()->where('slug', $data['category'])->first();
                $brand = Brand::query()->firstOrCreate(['slug' => Str::slug($data['brand'])], ['name' => $data['brand']]);

                $product = new Product([
                    'name' => $data['name'],
                    'slug' => 'demo-'.Str::slug($data['name']),
                    'category_id' => $category?->id,
                    'brand_id' => $brand->id,
                    'short_description' => $data['short'],
                    'description' => $data['short']."\n\nProducto de demostración: no corresponde a un artículo real.",
                    'specifications' => [['label' => 'Garantía', 'value' => '6 meses'], ['label' => 'Origen', 'value' => 'Importado']],
                    'margin_percent' => '30',
                    'tax_rate' => '19',
                    'is_featured' => $data['featured'] ?? false,
                ]);
                $product->status = ProductStatus::Published;
                $product->published_at = now()->subMinutes(random_int(1, 5000));
                $product->save();

                foreach ($data['variants'] ?? [null] as $index => $variantName) {
                    $variant = ProductVariant::query()->create([
                        'product_id' => $product->id,
                        'sku' => $product->code.($variantName ? '-'.($index + 1) : ''),
                        'name' => $variantName,
                        'options' => $variantName ? ['color' => $variantName] : null,
                        'is_default' => $index === 0,
                        'is_active' => true,
                        'sort_order' => $index,
                    ]);

                    $offer = SupplierOffer::query()->create([
                        'supplier_id' => $supplier->id,
                        'product_variant_id' => $variant->id,
                        'cost' => $data['cost'],
                        'cost_tax_rate' => '19',
                        'availability_status' => $index === 2 ? AvailabilityStatus::OutOfStock : AvailabilityStatus::ReportedAvailable,
                        'availability_updated_at' => now(),
                    ]);

                    $variant->forceFill(['preferred_offer_id' => $offer->id])->save();
                    $variant->load(['product.organization', 'product.category', 'offers']);

                    $minimum = (int) $pricing->breakdown($variant)?->minimumPrice;
                    $variant->forceFill([
                        'price' => $minimum,
                        'compare_at_price' => ($data['promo'] ?? false) ? (int) (ceil($minimum * 1.25 / 1000) * 1000) : null,
                        'own_stock' => $data['stock'] ?? 0,
                    ])->save();
                }
            }
        });

        $this->info('Catálogo de demostración creado: '.count(self::PRODUCTS).' productos publicados.');

        return self::SUCCESS;
    }

    private function remove(): void
    {
        $supplier = Supplier::query()->where('name', self::SUPPLIER_NAME)->first();

        if ($supplier === null) {
            $this->info('No hay catálogo de demostración.');

            return;
        }

        DB::transaction(function () use ($supplier): void {
            $productIds = Product::withTrashed()->where('slug', 'like', 'demo-%')
                ->whereHas('variants.offers', fn ($query) => $query->where('supplier_id', $supplier->id))
                ->pluck('id');

            if (DB::table('order_items')->whereIn('product_id', $productIds)->exists()) {
                throw new \RuntimeException('Hay pedidos con productos de demostración: elimínalos primero desde la base de datos de pruebas.');
            }

            $variantIds = ProductVariant::query()->whereIn('product_id', $productIds)->pluck('id');
            ProductVariant::query()->whereIn('id', $variantIds)->update(['preferred_offer_id' => null]);
            DB::table('offer_cost_changes')->whereIn('supplier_offer_id', SupplierOffer::query()->whereIn('product_variant_id', $variantIds)->select('id'))->delete();
            SupplierOffer::query()->whereIn('product_variant_id', $variantIds)->delete();
            DB::table('variant_price_changes')->whereIn('product_variant_id', $variantIds)->delete();
            DB::table('inventory_movements')->whereIn('product_variant_id', $variantIds)->delete();
            ProductVariant::query()->whereIn('id', $variantIds)->delete();
            DB::table('product_images')->whereIn('product_id', $productIds)->delete();
            Product::withTrashed()->whereIn('id', $productIds)->forceDelete();
            $supplier->forceDelete();
        });

        $this->info('Catálogo de demostración eliminado.');
    }
}
