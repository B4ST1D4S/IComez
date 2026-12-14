<?php

namespace App\Domain\CatalogSync;

use App\Domain\Catalog\ProductReference;
use App\Domain\Catalog\SlugGenerator;
use App\Enums\AvailabilityStatus;
use App\Enums\CatalogChangeType;
use App\Enums\CostBasis;
use App\Enums\ProductStatus;
use App\Jobs\DownloadCatalogImages;
use App\Models\CatalogChange;
use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use App\Models\CatalogSourceItem;
use App\Models\CatalogSyncRun;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SupplierOffer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aplica el catálogo del proveedor sobre IComez (ADR-010):
 * - Producto nuevo de una categoría elegida → se crea una copia «Importado» (sin precio,
 *   sin publicar) con variante, oferta y fotos descargadas.
 * - Producto ya conocido → solo se actualizan costo y disponibilidad de la oferta.
 *   Nombre, fotos, descripción y precio de venta nunca se sobrescriben.
 * - Producto que dejó de aparecer → su oferta pasa a «Agotada».
 * - Catálogo sin precios (opción «importar sin costo») → la oferta queda con costo pendiente;
 *   el costo, la cantidad y la disponibilidad que registre el proveedor en IComez no se borran.
 *
 * Además (ADR-016) deja cada sincronización registrada, anota las novedades producto por
 * producto y guarda la copia de lo que publica el proveedor (también lo no importado).
 */
class CatalogSynchronizer
{
    /** Si llega menos de esta fracción de lo que había, no se marca nada como agotado (protege ante fallas del proveedor). */
    private const MIN_COMPLETENESS = 0.5;

    /** @var list<array<string, mixed>> Novedades por guardar al final. */
    private array $changes = [];

    public function __construct(private SlugGenerator $slugs, private ReferencePriceProfit $referencePricing) {}

    /**
     * @param  list<ExternalProduct>  $products
     * @param  bool  $isComplete  La lista es el catálogo completo (permite marcar agotados).
     * @param  ?User  $user  Quien la ejecutó; null = sincronización automática.
     */
    public function sync(CatalogSource $source, array $products, bool $isComplete = true, ?User $user = null): SyncResult
    {
        if (! $source->isAuthorized()) {
            throw new CatalogSyncException('El proveedor no tiene registrada la autorización para leer su catálogo (ficha del proveedor).');
        }

        $result = new SyncResult;
        $result->received = count($products);
        $this->changes = [];

        DB::transaction(function () use ($source, $products, $isComplete, $result, $user): void {
            $run = CatalogSyncRun::query()->create([
                'organization_id' => $source->organization_id,
                'catalog_source_id' => $source->id,
                'user_id' => $user?->id,
                'status' => 'running',
                'started_at' => now(),
            ]);
            $result->runId = $run->id;

            $mappings = $this->mappings($source, $products);
            $knownItems = CatalogSourceItem::query()->where('catalog_source_id', $source->id)->pluck('external_id')->flip();
            $offers = SupplierOffer::query()
                ->with('variant:id,product_id')
                ->where('catalog_source_id', $source->id)
                ->whereIn('supplier_reference', array_map(fn (ExternalProduct $p) => $p->externalId, $products))
                ->get()
                ->keyBy('supplier_reference');
            /** @var array<string, int> $offerIds */
            $offerIds = [];

            foreach ($products as $external) {
                $offer = $offers->get($external->externalId);

                if ($offer instanceof SupplierOffer) {
                    $this->updateOffer($source, $offer, $external, $result);
                    $offerIds[$external->externalId] = $offer->id;

                    continue;
                }

                $mapping = $mappings->get($external->category);

                if (! $mapping instanceof CatalogSourceCategory || ! $mapping->import_enabled || ! $external->isAvailable()) {
                    $result->skippedCategories++;

                    // Solo se avisa lo que aparece por primera vez (no en la primera lectura del catálogo).
                    if ($knownItems->isNotEmpty() && ! $knownItems->has($external->externalId)) {
                        $this->note(CatalogChangeType::Discovered, $external);
                        $result->discovered++;
                    }

                    continue;
                }

                $created = $this->createProduct($source, $external, $mapping->category_id);
                $offerIds[$external->externalId] = $created->id;
                $this->note(CatalogChangeType::Created, $external, $created, newCost: $external->unitCost);
                $result->created++;
            }

            if ($isComplete) {
                $this->markMissing($source, $products, $result);
            }

            $this->storeItems($source, $products, $offerIds, $isComplete);
            $this->storeChanges($source, $run);

            $run->forceFill([
                'status' => $result->status(),
                'stats' => $result->stats(),
                'message' => $result->summary(),
                'finished_at' => now(),
            ])->save();
        });

        $source->forceFill([
            'last_synced_at' => now(),
            'last_status' => $result->status(),
            'last_message' => $result->summary(),
            'last_stats' => $result->stats(),
        ])->save();

        return $result;
    }

    /**
     * Crea el producto «Importado» con su variante y su oferta. También lo usa la
     * importación manual de productos sueltos (ImportCatalogItems).
     *
     * Cada proveedor crea su propio producto aunque la referencia ya exista: así se ven las
     * estadísticas de cada uno. Los repetidos se unen a mano desde «Repetidos» (D-35).
     */
    public function createProduct(CatalogSource $source, ExternalProduct $external, ?int $categoryId): SupplierOffer
    {
        $name = ProductNameFormatter::format($external->name);

        $product = new Product([
            'name' => $name,
            'reference' => $external->reference ?? ProductReference::fromName($external->name),
            'slug' => $this->slugs->forProduct($name),
            'category_id' => $categoryId,
            'description' => filled($external->description) ? trim((string) $external->description) : null,
        ]);
        $product->status = ProductStatus::Imported;
        $product->save();

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => $product->code,
            'is_default' => true,
            'is_active' => true,
        ]);

        $offer = $this->newOffer($source, $external, $variant);

        $variant->forceFill(['preferred_offer_id' => $offer->id])->save();
        $this->referencePricing->apply($offer, $source);

        if ($external->imageUrls !== []) {
            DownloadCatalogImages::dispatch($product->id, $external->imageUrls)->afterCommit();
        }

        return $offer;
    }

    private function newOffer(CatalogSource $source, ExternalProduct $external, ProductVariant $variant): SupplierOffer
    {
        $offer = new SupplierOffer([
            'supplier_id' => $source->supplier_id,
            'product_variant_id' => $variant->id,
            'supplier_reference' => $external->externalId,
            'supplier_product_name' => $external->name,
            'cost' => $external->unitCost,
            'cost_pending' => ! $external->hasCost(),
            'cost_tax_rate' => $source->cost_tax_rate,
            'cost_basis' => CostBasis::Unit,
            'units_per_basis' => 1,
            'inbound_cost' => 0,
            'availability_status' => AvailabilityStatus::ReportedAvailable,
            'availability_updated_at' => now(),
            'reported_quantity' => $external->reportedQuantity,
            'reference_price' => $external->referencePrice,
            'notes' => $external->packInfo,
            'is_active' => true,
        ]);
        $offer->costChangeSource = 'sync';
        $offer->forceFill(['catalog_source_id' => $source->id, 'source_seen_at' => now()])->save();
        $offer->setRelation('variant', $variant);

        return $offer;
    }

    /**
     * Registra las categorías del proveedor (con sugerencia de categoría IComez) y cuenta sus productos.
     *
     * @param  list<ExternalProduct>  $products
     * @return Collection<string, CatalogSourceCategory>
     */
    private function mappings(CatalogSource $source, array $products): Collection
    {
        $counts = array_count_values(array_map(fn (ExternalProduct $p) => $p->category, $products));
        $existing = $source->categoryMappings()->get()->keyBy('external_name');

        foreach ($counts as $name => $count) {
            $mapping = $existing->get($name) ?? new CatalogSourceCategory([
                'external_name' => $name,
                'category_id' => $this->suggestCategory((string) $name)?->id,
            ]);
            $mapping->catalog_source_id = $source->id;
            $mapping->products_seen = $count;
            $mapping->save();
            $existing->put($name, $mapping);
        }

        return $existing;
    }

    private function updateOffer(CatalogSource $source, SupplierOffer $offer, ExternalProduct $external, SyncResult $result): void
    {
        $oldCost = $offer->cost;
        $previous = ['reference_price' => $offer->reference_price, 'cost' => $offer->cost];
        $wasOutOfStock = $offer->availability_status === AvailabilityStatus::OutOfStock;

        // Sin precio en el catálogo: se conserva el costo (el que registró el proveedor o el pendiente).
        $cost = $external->hasCost() ? $external->unitCost : $offer->cost;
        // Si el catálogo no publica cantidad o precio sugerido, se conserva lo que registró el proveedor.
        $quantity = $external->reportedQuantity ?? ($offer->supplier_updated_at !== null ? $offer->reported_quantity : null);
        $isAvailable = $external->isAvailable() && $offer->supplier_available !== false && ($quantity === null || $quantity > 0);

        $offer->costChangeSource = 'sync';
        $offer->fill([
            'cost' => $cost,
            'cost_pending' => $offer->cost_pending && ! $external->hasCost(),
            'supplier_product_name' => $external->name,
            'notes' => $external->packInfo,
            'availability_status' => $isAvailable ? AvailabilityStatus::ReportedAvailable : AvailabilityStatus::OutOfStock,
            'reported_quantity' => $quantity,
            'reference_price' => $external->referencePrice ?? ($offer->supplier_updated_at !== null ? $offer->reference_price : null),
        ]);

        if ($offer->isDirty('cost')) {
            $result->costChanged++;
            $this->note($cost > $oldCost ? CatalogChangeType::CostUp : CatalogChangeType::CostDown, $external, $offer, $oldCost, $cost);
        }

        if ($offer->isDirty('availability_status')) {
            $offer->availability_updated_at = now();

            if ($wasOutOfStock && $isAvailable) {
                $result->backInStock++;
                $this->note(CatalogChangeType::BackInStock, $external, $offer);
            } elseif (! $isAvailable) {
                $result->markedOutOfStock++;
                $this->note(CatalogChangeType::OutOfStock, $external, $offer);
            }
        }

        $offer->source_seen_at = now();
        $offer->save();
        $result->updated++;

        // Opción del catálogo: precio desde el «Detal» del proveedor (ganancia = detal − costo + mensajería).
        $this->referencePricing->apply($offer, $source, $previous);

        // Si el proveedor publica descripción (Treinta) y el producto no tiene, se completa; nunca se sobrescribe.
        if (filled($external->description)) {
            Product::query()->whereKey($offer->variant->product_id)->whereNull('description')->update(['description' => trim((string) $external->description)]);
        }
    }

    /** @param list<ExternalProduct> $products */
    private function markMissing(CatalogSource $source, array $products, SyncResult $result): void
    {
        $query = SupplierOffer::query()
            ->where('catalog_source_id', $source->id)
            ->where('availability_status', '!=', AvailabilityStatus::OutOfStock->value)
            // Se compara contra las referencias recibidas (no contra la hora): dos sincronizaciones
            // en el mismo segundo no deben confundir lo que desapareció.
            ->whereNotIn('supplier_reference', array_map(fn (ExternalProduct $p) => $p->externalId, $products) ?: ['']);

        $known = SupplierOffer::query()->where('catalog_source_id', $source->id)->count();

        if ($known > 10 && count($products) < $known * self::MIN_COMPLETENESS) {
            $result->warnings[] = 'El proveedor devolvió muchos menos productos de lo normal; no se marcó nada como agotado.';

            return;
        }

        foreach ((clone $query)->with('variant:id,product_id')->get() as $offer) {
            $this->changes[] = [
                'type' => CatalogChangeType::OutOfStock->value,
                'external_id' => (string) $offer->supplier_reference,
                'external_name' => (string) ($offer->supplier_product_name ?? $offer->code),
                'external_category' => null,
                'supplier_offer_id' => $offer->id,
                'product_id' => $offer->variant->product_id,
                'old_cost' => null,
                'new_cost' => null,
            ];
        }

        $result->markedOutOfStock += $query->update([
            'availability_status' => AvailabilityStatus::OutOfStock->value,
            'availability_updated_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function note(CatalogChangeType $type, ExternalProduct $external, ?SupplierOffer $offer = null, ?int $oldCost = null, ?int $newCost = null): void
    {
        $this->changes[] = [
            'type' => $type->value,
            'external_id' => $external->externalId,
            'external_name' => Str::limit($external->name, 250, ''),
            'external_category' => Str::limit($external->category, 250, ''),
            'supplier_offer_id' => $offer?->id,
            'product_id' => $offer?->variant->product_id,
            'old_cost' => $oldCost,
            'new_cost' => $newCost,
        ];
    }

    private function storeChanges(CatalogSource $source, CatalogSyncRun $run): void
    {
        $now = now();

        foreach (array_chunk($this->changes, 500) as $chunk) {
            CatalogChange::query()->insert(array_map(fn (array $change) => $change + [
                'organization_id' => $source->organization_id,
                'catalog_source_id' => $source->id,
                'catalog_sync_run_id' => $run->id,
                'created_at' => $now,
            ], $chunk));
        }

        $this->changes = [];
    }

    /**
     * Guarda la copia de lo que publica el proveedor (todo, importado o no).
     *
     * @param  list<ExternalProduct>  $products
     * @param  array<string, int>  $offerIds
     */
    private function storeItems(CatalogSource $source, array $products, array $offerIds, bool $isComplete): void
    {
        $now = now();
        $rows = [];

        foreach ($products as $external) {
            $rows[$external->externalId] = [
                'organization_id' => $source->organization_id,
                'catalog_source_id' => $source->id,
                'external_id' => $external->externalId,
                'name' => Str::limit($external->name, 250, ''),
                'external_category' => Str::limit($external->category, 250, ''),
                'unit_cost' => $external->unitCost,
                'pack_info' => $external->packInfo !== null ? Str::limit($external->packInfo, 250, '') : null,
                'reported_quantity' => $external->reportedQuantity,
                'reference_price' => $external->referencePrice,
                'description' => $external->description,
                'image_urls' => json_encode(array_slice($external->imageUrls, 0, 6)),
                'is_visible' => $external->isVisible,
                'fingerprint' => $external->fingerprint,
                'supplier_offer_id' => $offerIds[$external->externalId] ?? null,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ];
        }

        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            CatalogSourceItem::query()->upsert(
                $chunk,
                ['catalog_source_id', 'external_id'],
                ['name', 'external_category', 'unit_cost', 'pack_info', 'reported_quantity', 'reference_price', 'description', 'image_urls', 'is_visible', 'fingerprint', 'supplier_offer_id', 'last_seen_at'],
            );
        }

        if ($isComplete && $rows !== []) {
            CatalogSourceItem::query()
                ->where('catalog_source_id', $source->id)
                ->whereNotIn('external_id', array_keys($rows))
                ->update(['is_visible' => false]);
        }
    }

    /** Sugiere la categoría de IComez por coincidencia de nombre (ej. «JUGUETERIA» → «Juguetes»). */
    private function suggestCategory(string $externalName): ?Category
    {
        $needle = Str::of($externalName)->ascii()->lower()->replaceMatches('/[^a-z ]/', '')->trim()->toString();

        if ($needle === '' || mb_strtoupper($externalName) === CatalogSourceCategory::UNCATEGORIZED) {
            return null;
        }

        $prefix = substr($needle, 0, 5);

        return Category::query()->active()->get()->first(function (Category $category) use ($needle, $prefix): bool {
            $name = Str::of($category->name)->ascii()->lower()->toString();

            return $name === $needle || str_starts_with($name, $prefix) || str_starts_with($needle, substr($name, 0, 5));
        });
    }
}
