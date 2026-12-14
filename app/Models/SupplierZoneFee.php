<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SupplierZoneFeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Domicilio que cobra un proveedor por entregar en una zona de «Zonas de envío» (D-38).
 * Una sola tarifa por proveedor y zona; cada cambio queda en la auditoría.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $supplier_id
 * @property int $shipping_zone_id
 * @property int $fee
 */
#[Fillable(['supplier_id', 'shipping_zone_id', 'fee'])]
class SupplierZoneFee extends Model
{
    /** @use HasFactory<SupplierZoneFeeFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return ['fee' => 'integer'];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<ShippingZone, $this> */
    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }
}
