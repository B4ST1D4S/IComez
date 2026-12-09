<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Historial de cambios de costo de una oferta de proveedor. Solo inserción.
 *
 * @property int $id
 * @property int $supplier_offer_id
 * @property ?int $old_cost
 * @property int $new_cost
 * @property string $source manual | import | sync
 * @property ?int $user_id
 * @property ?Carbon $created_at
 * @property-read ?User $user
 */
#[Fillable(['supplier_offer_id', 'old_cost', 'new_cost', 'source', 'user_id'])]
class OfferCostChange extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['old_cost' => 'integer', 'new_cost' => 'integer'];
    }

    /** @return BelongsTo<SupplierOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(SupplierOffer::class, 'supplier_offer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
