<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVisibleCode;
use App\Support\CurrentOrganization;
use App\Support\MediaStorage;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Producto maestro (glosario). Código PROD-000001. El estado solo cambia mediante
 * App\Domain\Catalog\Actions\ChangeProductStatus, que valida transiciones y reglas.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property string $name
 * @property ?string $reference Referencia o modelo (p. ej. 602-A)
 * @property string $slug
 * @property ?int $category_id
 * @property ?int $brand_id
 * @property ProductStatus $status
 * @property ?string $margin_percent
 * @property ?string $tax_rate
 * @property ?int $margin_amount
 * @property ?int $shipping_included
 * @property ?int $extra_cost
 * @property ?string $short_description
 * @property ?string $video_path
 * @property ?string $description
 * @property ?string $seo_title
 * @property ?string $seo_description
 * @property bool $is_featured
 * @property ?int $store_rank Puesto en la vitrina: 1 sale primero; vacío = orden de siempre (D-53)
 * @property ?array<int, array{label: string, value: string}> $specifications
 * @property ?Carbon $published_at
 * @property ?Carbon $auto_paused_at Agotado automático por el proveedor (ADR-018)
 * @property ?int $merged_into_id Producto al que se unió este repetido (D-35)
 * @property-read ?Product $mergedInto
 * @property-read Organization $organization
 * @property-read ?Category $category
 * @property-read ?Brand $brand
 * @property-read ?ProductVariant $defaultVariant
 * @property-read Collection<int, ProductVariant> $variants
 * @property-read Collection<int, ProductImage> $images
 */
#[Fillable([
    'name', 'reference', 'slug', 'brand_id', 'category_id', 'short_description', 'description',
    'specifications', 'video_path', 'margin_percent', 'margin_amount', 'tax_rate', 'shipping_included', 'extra_cost', 'is_featured', 'seo_title', 'seo_description',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use Auditable, BelongsToOrganization, HasFactory, HasVisibleCode, SoftDeletes;

    /**
     * Referencias (en minúscula) que se repiten en productos vigentes de la organización (D-35).
     * Subconsulta para «lower(reference) in (...)» con la organización como parámetro: así la base
     * la calcula una sola vez (antes se recalculaba por cada producto y tardaba casi un segundo).
     */
    public const DUPLICATE_REFERENCES_SQL = 'select lower(d.reference) from products d where d.organization_id = ?'
        ." and d.deleted_at is null and d.merged_into_id is null and d.status not in ('archived', 'rejected')"
        ." and coalesce(trim(d.reference), '') <> '' group by lower(d.reference) having count(*) > 1";

    public static function codePrefix(): string
    {
        return 'PROD';
    }

    public static function codeDigits(): int
    {
        return 6;
    }

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'pending_review', 'is_featured' => false, 'auto_paused_at' => null];

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'specifications' => 'array',
            'margin_percent' => 'decimal:4',
            'tax_rate' => 'decimal:2',
            'margin_amount' => 'integer',
            'shipping_included' => 'integer',
            'extra_cost' => 'integer',
            'is_featured' => 'boolean',
            'store_rank' => 'integer',
            'published_at' => 'datetime',
            'auto_paused_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Product, $this> Producto al que se unió este repetido. */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasOne<ProductVariant, $this> */
    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasManyThrough<SupplierOffer, ProductVariant, $this> */
    public function offers(): HasManyThrough
    {
        return $this->hasManyThrough(SupplierOffer::class, ProductVariant::class);
    }

    /** @param Builder<Product> $query */
    /**
     * Orden de la vitrina (D-53): primero los productos con puesto (1, 2, 3…); los demás
     * siguen con el orden que se agregue después.
     */
    public function scopeRankedFirst(Builder $query): void
    {
        $query->orderByRaw('products.store_rank is null')->orderBy('products.store_rank');
    }

    /** Productos vigentes cuya referencia se repite en otro producto de la organización (D-35). */
    public function scopeWithRepeatedReference(Builder $query): void
    {
        $query->whereRaw('lower(products.reference) in ('.self::DUPLICATE_REFERENCES_SQL.')', [app(CurrentOrganization::class)->id()]);
    }

    public function scopeVisibleInStore(Builder $query): void
    {
        $query->whereIn('status', [ProductStatus::Published->value, ProductStatus::OutOfStock->value]);
    }

    /** Margen propio o heredado de la categoría. Null = sin definir (no se puede publicar). */
    public function resolvedMarginPercent(): ?string
    {
        return $this->margin_percent !== null ? (string) $this->margin_percent : $this->category?->resolvedMarginPercent();
    }

    /** Hay una ganancia definida: pesos fijos del producto o margen % propio o de su categoría. */
    public function hasMarginDefined(): bool
    {
        return $this->margin_amount !== null || $this->resolvedMarginPercent() !== null;
    }

    /** Gastos por unidad propios del producto que se suman al precio (envío incluido + otros). */
    public function extraUnitCosts(): int
    {
        return (int) $this->shipping_included + (int) $this->extra_cost;
    }

    /** Tarifa de IVA de venta propia o heredada. */
    public function resolvedTaxRate(): ?string
    {
        return $this->tax_rate !== null ? (string) $this->tax_rate : $this->category?->resolvedTaxRate();
    }

    /**
     * Abreviatura del proveedor actual (VTC_01): el de la oferta vigente de la primera variante
     * vendible. Solo la abreviatura, nunca costos. Null si el producto no tiene proveedor.
     */
    public function supplierShortCode(): ?string
    {
        $variant = $this->storeVariants()->firstWhere('is_default', true) ?? $this->storeVariants()->first();

        return $variant?->costOffer()?->supplier?->short_code;
    }

    /** URL del video corto del producto (ADR-020), si tiene. */
    public function videoUrl(): ?string
    {
        return $this->video_path ? Storage::disk(MediaStorage::DISK)->url($this->video_path) : null;
    }

    public function primaryImage(): ?ProductImage
    {
        return $this->images->first();
    }

    /**
     * Variantes que se pueden mostrar en la tienda (activas y con precio).
     *
     * @return Collection<int, ProductVariant>
     */
    public function storeVariants(): Collection
    {
        // Cada variante conoce su producto sin otra consulta (isSellable revisa si está agotado).
        return $this->variants->filter(fn (ProductVariant $variant) => $variant->is_active && $variant->price !== null)
            ->each(fn (ProductVariant $variant) => $variant->relationLoaded('product') || $variant->setRelation('product', $this))
            ->values();
    }

    /** Precio «desde» para tarjetas: el menor entre las variantes vendibles (o todas si ninguna lo es). */
    public function storePrice(): ?int
    {
        return $this->storePriceVariant()?->price;
    }

    /** Variante que define el precio «desde» de la tarjeta. */
    public function storePriceVariant(): ?ProductVariant
    {
        $variants = $this->storeVariants();
        $sellable = $variants->filter(fn (ProductVariant $variant) => $variant->isSellable());

        return ($sellable->isNotEmpty() ? $sellable : $variants)->sortBy('price')->first();
    }

    /** Precio «antes» de la variante más barata, si tiene promoción. */
    public function storeCompareAtPrice(): ?int
    {
        $cheapest = $this->storeVariants()->sortBy('price')->first();

        return $cheapest?->compare_at_price !== null && $cheapest->compare_at_price > (int) $cheapest->price ? $cheapest->compare_at_price : null;
    }

    public function isAvailableInStore(): bool
    {
        return $this->status === ProductStatus::Published && $this->storeVariants()->contains(fn (ProductVariant $variant) => $variant->isSellable());
    }

    /** Unidades propias listas para entrega inmediata, sumando sus variantes (D-68). */
    public function immediateStockQuantity(): int
    {
        return (int) $this->storeVariants()->filter(fn (ProductVariant $variant) => $variant->isSellable())
            ->sum(fn (ProductVariant $variant) => $variant->availableOwnStock());
    }

    /** Solo quedan las unidades propias: ningún proveedor lo tiene disponible (para «¡Últimas N!»). */
    public function hasOnlyOwnStock(): bool
    {
        return ! $this->storeVariants()->contains(fn (ProductVariant $variant) => $variant->sellsThroughSupplier());
    }

    /** Hay stock propio para entrega inmediata en alguna variante. */
    public function hasImmediateStock(): bool
    {
        return $this->storeVariants()->contains(fn (ProductVariant $variant) => $variant->availableOwnStock() > 0);
    }

    /**
     * Foto para el panel: la propia; si aún no se descarga, la del catálogo del proveedor.
     */
    public function thumbnailUrl(): ?string
    {
        $own = $this->primaryImage()?->thumbUrl();

        if ($own !== null) {
            return $own;
        }

        $offers = $this->defaultVariant === null ? collect() : $this->defaultVariant->offers;

        // Con «offers.catalogSourceItem» precargado no hace una consulta por fila (D-54).
        if ($offers->isNotEmpty() && $offers->every(fn (SupplierOffer $offer) => $offer->relationLoaded('catalogSourceItem'))) {
            return $offers->map->catalogSourceItem->filter()->first()?->firstImageUrl();
        }

        $offerIds = $offers->pluck('id');

        return $offerIds->isEmpty() ? null : CatalogSourceItem::query()->whereIn('supplier_offer_id', $offerIds)->first()?->firstImageUrl();
    }

    public function storeUrl(): string
    {
        return route('store.product', $this->slug);
    }
}
