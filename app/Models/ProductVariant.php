<?php

namespace App\Models;

use App\Enums\ProductStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Variante vendible (SKU). Las ofertas de proveedor, el precio publicado y el stock
 * propio viven aquí (ADR-003). El precio solo cambia con UpdateVariantPrice (deja historial)
 * y el stock solo con RecordInventoryMovement.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $product_id
 * @property string $sku
 * @property ?string $name
 * @property ?array<string, string> $options
 * @property bool $is_default
 * @property bool $is_active
 * @property ?int $price
 * @property ?int $compare_at_price
 * @property ?string $promotion_percent % de descuento de la promoción
 * @property ?Carbon $promotion_starts_at
 * @property ?Carbon $promotion_ends_at
 * @property ?int $promotion_regular_price Precio normal mientras la promoción está activa
 * @property int $own_stock
 * @property int $reserved_stock
 * @property ?int $preferred_offer_id
 * @property-read Product $product
 * @property-read Collection<int, SupplierOffer> $offers
 */
#[Fillable([
    'product_id', 'sku', 'name', 'options', 'barcode', 'is_default', 'is_active',
    'compare_at_price', 'preferred_offer_id', 'weight_grams', 'sort_order',
])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_default' => false, 'is_active' => true, 'own_stock' => 0, 'reserved_stock' => 0, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'price' => 'integer',
            'compare_at_price' => 'integer',
            'promotion_percent' => 'decimal:4',
            'promotion_starts_at' => 'datetime',
            'promotion_ends_at' => 'datetime',
            'promotion_regular_price' => 'integer',
            'own_stock' => 'integer',
            'reserved_stock' => 'integer',
        ];
    }

    /** La promoción ya bajó el precio (no solo está programada). */
    public function hasActivePromotion(): bool
    {
        return $this->promotion_regular_price !== null;
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<InventoryLot, $this> */
    public function lots(): HasMany
    {
        return $this->hasMany(InventoryLot::class);
    }

    /** @return HasMany<SupplierOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class);
    }

    /** @return BelongsTo<SupplierOffer, $this> */
    public function preferredOffer(): BelongsTo
    {
        return $this->belongsTo(SupplierOffer::class, 'preferred_offer_id');
    }

    /** @return HasMany<VariantPriceChange, $this> */
    public function priceChanges(): HasMany
    {
        return $this->hasMany(VariantPriceChange::class)->latest('created_at');
    }

    /** @return HasMany<InventoryMovement, $this> */
    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)->latest('created_at');
    }

    /** Stock propio libre (no reservado). */
    public function availableOwnStock(): int
    {
        return max(0, $this->own_stock - $this->reserved_stock);
    }

    /**
     * Oferta que define el costo y a quién se le compra (D-35). Entre las ofertas activas
     * que permiten vender gana la de menor costo: así el cliente recibe el mejor precio,
     * sin importar la prioridad. Una oferta con costo pendiente nunca le gana a una con costo.
     * A igual costo desempata la prioridad del proveedor (1 primero; sin prioridad, al final)
     * y después la oferta preferida del producto.
     * Si la elegida se agota, sigue la siguiente que tenga existencias.
     * Si ninguna tiene, se usa el mismo orden entre las activas para mostrar el costo.
     */
    public function costOffer(): ?SupplierOffer
    {
        $offers = $this->relationLoaded('offers') ? $this->offers : $this->offers()->get();
        $active = $offers->where('is_active', true);

        if ($active->isEmpty()) {
            return null;
        }

        $active->loadMissing('supplier');

        $ordered = $active->sortBy(fn (SupplierOffer $offer) => [
            $offer->cost_pending ? 1 : 0,
            $offer->unitCostWithoutTax(),
            $offer->supplier->priority ?? PHP_INT_MAX,
            $offer->id === $this->preferred_offer_id ? 0 : 1,
        ]);

        return $ordered->first(fn (SupplierOffer $offer) => $offer->availability_status->allowsSelling()) ?? $ordered->first();
    }

    /** Se puede vender: stock propio libre o al menos una oferta activa que lo permita. */
    public function isSellable(): bool
    {
        if (! $this->is_active || $this->price === null) {
            return false;
        }

        // Producto marcado «Agotado» (a mano o por la sincronización): se ve, pero no se vende (D-58).
        $productStatus = $this->relationLoaded('product')
            ? $this->product->status
            : $this->product()->value('status');

        if ($productStatus === ProductStatus::OutOfStock || $productStatus === ProductStatus::OutOfStock->value) {
            return false;
        }

        if ($this->availableOwnStock() > 0) {
            return true;
        }

        return $this->sellsThroughSupplier();
    }

    /** Algún proveedor lo tiene disponible para vender (además del stock propio, si hay). */
    public function sellsThroughSupplier(): bool
    {
        $offers = $this->relationLoaded('offers') ? $this->offers : $this->offers()->get();

        return $offers->contains(fn (SupplierOffer $offer) => $offer->is_active && $offer->availability_status->allowsSelling());
    }

    /** Si el cliente debe saber que la disponibilidad se confirma con el proveedor. */
    public function requiresSupplierConfirmation(): bool
    {
        return $this->availableOwnStock() === 0;
    }

    public function displayName(): string
    {
        return $this->name ? $this->product->name.' — '.$this->name : $this->product->name;
    }
}
