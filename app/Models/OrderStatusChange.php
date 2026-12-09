<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Historial de estados del pedido (solo inserción). dimension: commercial | payment | logistics.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property string $dimension
 * @property ?string $from_status
 * @property string $to_status
 * @property ?int $user_id
 * @property ?string $note
 * @property Carbon $created_at
 * @property-read ?User $user
 */
class OrderStatusChange extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    public const DIMENSIONS = [
        'commercial' => 'Comercial',
        'payment' => 'Financiero',
        'logistics' => 'Logístico',
        'supplier' => 'Proveedor',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
