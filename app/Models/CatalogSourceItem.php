<?php

namespace App\Models;

use App\Enums\CatalogChangeType;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\CatalogSourceItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Producto tal como lo publica el proveedor en su catálogo (ADR-016), se haya importado
 * o no. Permite ver lo que quedó por fuera e importarlo a mano.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $catalog_source_id
 * @property string $external_id
 * @property string $name
 * @property string $external_category
 * @property int $unit_cost
 * @property ?string $pack_info
 * @property ?list<string> $image_urls
 * @property ?string $fingerprint Huella de la lista del proveedor (Treinta)
 * @property bool $is_visible
 * @property ?int $supplier_offer_id
 * @property ?int $reported_quantity
 * @property ?int $reference_price
 * @property ?string $description
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property-read CatalogSource $source
 * @property-read ?SupplierOffer $offer
 */
class CatalogSourceItem extends Model
{
    /** @use HasFactory<CatalogSourceItemFactory> */
    use BelongsToOrganization, HasFactory;

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['supplier_offer_id' => null, 'pack_info' => null, 'image_urls' => null, 'is_visible' => true];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'integer',
            'image_urls' => 'array',
            'is_visible' => 'boolean',
            'reported_quantity' => 'integer',
            'reference_price' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CatalogSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(CatalogSource::class, 'catalog_source_id');
    }

    /** @return BelongsTo<SupplierOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(SupplierOffer::class, 'supplier_offer_id');
    }

    /**
     * Novedades del mismo producto (se filtran por catálogo con whereColumn o en memoria).
     *
     * @return HasMany<CatalogChange, $this>
     */
    public function catalogChanges(): HasMany
    {
        return $this->hasMany(CatalogChange::class, 'external_id', 'external_id');
    }

    /**
     * Enlace de su categoría del proveedor con la de IComez (se filtra por catálogo en memoria).
     *
     * @return HasOne<CatalogSourceCategory, $this>
     */
    public function mapping(): HasOne
    {
        return $this->hasOne(CatalogSourceCategory::class, 'external_name', 'external_category');
    }

    public function firstImageUrl(): ?string
    {
        return $this->image_urls[0] ?? null;
    }

    public function product(): ?Product
    {
        return $this->offer?->variant->product;
    }

    /** Categoría de IComez: la del producto si ya se importó; si no, la que tiene enlazada su categoría del proveedor. */
    public function icomezCategoryId(): ?int
    {
        if ($this->supplier_offer_id !== null) {
            return $this->product()?->category_id;
        }

        $mapping = $this->mapping;

        return $mapping !== null && $mapping->catalog_source_id === $this->catalog_source_id ? $mapping->category_id : null;
    }

    /** Última novedad sin revisar de este producto, si la hay. */
    public function pendingChange(): ?CatalogChange
    {
        return $this->catalogChanges
            ->where('catalog_source_id', $this->catalog_source_id)
            ->whereNull('reviewed_at')
            ->sortByDesc('id')
            ->first();
    }

    /**
     * Sin categoría de IComez: importado sin categoría, o sin importar y su categoría del
     * proveedor no está enlazada a ninguna.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithoutCategory(Builder $query): void
    {
        $query->where(fn (Builder $inner) => $inner
            ->whereHas('offer.variant.product', fn (Builder $product) => $product->whereNull('category_id'))
            ->orWhere(fn (Builder $notImported) => $notImported
                ->whereNull('supplier_offer_id')
                ->whereNotExists(fn ($mapping) => $mapping->selectRaw('1')->from('catalog_source_categories')
                    ->whereColumn('catalog_source_categories.catalog_source_id', 'catalog_source_items.catalog_source_id')
                    ->whereColumn('catalog_source_categories.external_name', 'catalog_source_items.external_category')
                    ->whereNotNull('catalog_source_categories.category_id'))));
    }

    /**
     * Con novedades sin revisar de los tipos indicados.
     *
     * @param  Builder<static>  $query
     * @param  list<CatalogChangeType>  $types
     */
    public function scopeWithPendingChange(Builder $query, array $types): void
    {
        $query->whereExists(fn ($change) => $change->selectRaw('1')->from('catalog_changes')
            ->whereColumn('catalog_changes.catalog_source_id', 'catalog_source_items.catalog_source_id')
            ->whereColumn('catalog_changes.external_id', 'catalog_source_items.external_id')
            ->whereNull('catalog_changes.reviewed_at')
            ->whereIn('catalog_changes.type', array_map(fn (CatalogChangeType $type) => $type->value, $types))
            // Solo la última pendiente: es la que se ve en la fila (D-62).
            ->whereRaw('catalog_changes.id = (select max(latest.id) from catalog_changes latest where latest.catalog_source_id = catalog_changes.catalog_source_id and latest.external_id = catalog_changes.external_id and latest.reviewed_at is null)'));
    }
}
