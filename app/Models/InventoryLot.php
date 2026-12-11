<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\InventoryLotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Lote del stock propio de una variante (base para el inventario; aún sin pantallas).
 * La cantidad disponible la mueven los movimientos de inventario (ADR-004).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $product_variant_id
 * @property ?int $supplier_id
 * @property string $code
 * @property ?Carbon $received_on
 * @property ?Carbon $manufactured_on
 * @property ?Carbon $expires_on
 * @property int $quantity_received
 * @property int $quantity_available
 * @property ?int $unit_cost Costo por unidad en pesos (nunca visible en la tienda)
 * @property ?string $notes
 */
#[Fillable(['product_variant_id', 'supplier_id', 'code', 'received_on', 'manufactured_on', 'expires_on', 'quantity_received', 'quantity_available', 'unit_cost', 'notes'])]
class InventoryLot extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<InventoryLotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'manufactured_on' => 'date',
            'expires_on' => 'date',
            'quantity_received' => 'integer',
            'quantity_available' => 'integer',
            'unit_cost' => 'integer',
        ];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<InventoryMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->isPast();
    }
}
