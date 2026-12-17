<?php

namespace App\Models;

use App\Enums\AvailabilityStatus;
use App\Enums\CostBasis;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVisibleCode;
use Database\Factories\SupplierOfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Oferta de un proveedor para una variante (glosario, ADR-003). Código OFE-000001.
 * No es inventario propio. Información confidencial: nunca se expone en la tienda.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property int $supplier_id
 * @property ?int $catalog_source_id
 * @property ?Carbon $source_seen_at
 * @property ?string $supplier_product_name
 * @property ?string $notes
 * @property int $product_variant_id
 * @property ?string $supplier_reference
 * @property int $cost
 * @property bool $cost_pending El proveedor aún no registra el costo (no se calcula precio ni se publica)
 * @property ?bool $supplier_available Disponibilidad que marcó el proveedor en IComez
 * @property ?Carbon $supplier_updated_at
 * @property string $cost_tax_rate
 * @property CostBasis $cost_basis
 * @property int $units_per_basis
 * @property int $inbound_cost
 * @property AvailabilityStatus $availability_status
 * @property ?int $reported_quantity
 * @property ?int $reference_price Precio al público sugerido por el proveedor (Treinta «Detal»)
 * @property ?Carbon $availability_updated_at
 * @property bool $is_active
 * @property-read Supplier $supplier
 * @property-read ProductVariant $variant
 */
#[Fillable([
    'supplier_id', 'product_variant_id', 'supplier_reference', 'supplier_product_name',
    'cost', 'cost_pending', 'cost_tax_rate', 'cost_basis', 'units_per_basis', 'inbound_cost',
    'availability_status', 'reported_quantity', 'supplier_available', 'supplier_updated_at', 'reference_price', 'availability_updated_at',
    'lead_time_days', 'warranty', 'notes', 'is_active',
])]
class SupplierOffer extends Model
{
    /** @use HasFactory<SupplierOfferFactory> */
    use Auditable, BelongsToOrganization, HasFactory, HasVisibleCode;

    public static function codePrefix(): string
    {
        return 'OFE';
    }

    public static function codeDigits(): int
    {
        return 6;
    }

    /** Origen del próximo cambio de costo ("manual", "import", "sync" o "supplier"); lo fija quien cambia el costo. */
    public string $costChangeSource = 'manual';

    protected static function booted(): void
    {
        // Historial de costos (sección 7: historial de precios del proveedor).
        static::created(function (SupplierOffer $offer): void {
            $offer->logCostChange(null);
        });

        static::updated(function (SupplierOffer $offer): void {
            if ($offer->wasChanged('cost')) {
                $offer->logCostChange((int) $offer->getOriginal('cost'));
            }
        });
    }

    private function logCostChange(?int $oldCost): void
    {
        OfferCostChange::query()->create([
            'supplier_offer_id' => $this->id,
            'old_cost' => $oldCost,
            'new_cost' => $this->cost,
            'source' => $this->costChangeSource,
            'user_id' => auth()->id(),
        ]);
    }

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['cost_basis' => 'unit', 'units_per_basis' => 1, 'inbound_cost' => 0, 'availability_status' => 'pending_confirmation', 'is_active' => true, 'cost_pending' => false];

    protected function casts(): array
    {
        return [
            'cost' => 'integer',
            'cost_pending' => 'boolean',
            'supplier_available' => 'boolean',
            'supplier_updated_at' => 'datetime',
            'cost_tax_rate' => 'decimal:2',
            'cost_basis' => CostBasis::class,
            'units_per_basis' => 'integer',
            'inbound_cost' => 'integer',
            'availability_status' => AvailabilityStatus::class,
            'reported_quantity' => 'integer',
            'reference_price' => 'integer',
            'availability_updated_at' => 'datetime',
            'source_seen_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    /**
     * Producto del catálogo en línea del proveedor ligado a esta oferta (foto de respaldo en el panel).
     *
     * @return HasOne<CatalogSourceItem, $this>
     */
    public function catalogSourceItem(): HasOne
    {
        return $this->hasOne(CatalogSourceItem::class, 'supplier_offer_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return HasMany<OfferCostChange, $this> */
    public function costChanges(): HasMany
    {
        return $this->hasMany(OfferCostChange::class)->latest('created_at');
    }

    /** Costo por unidad sin IVA (solo para comparar ofertas). */
    public function unitCostWithoutTax(): int
    {
        return (int) bcceil(bcdiv((string) $this->cost, (string) max(1, $this->units_per_basis), 4));
    }
}
