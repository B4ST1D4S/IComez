<?php

namespace App\Models;

use App\Enums\CommissionBasis;
use App\Enums\CommissionStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SellerCommissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Comisión de un vendedor por un pedido (ADR-017). Se crea con el pedido y cambia de
 * estado solo con App\Domain\Sellers\SellerCommissions; la auditoría guarda el historial.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $seller_id
 * @property CommissionStatus $status
 * @property ?string $rate
 * @property CommissionBasis $basis Sobre la venta o sobre la ganancia (D-33)
 * @property int $base_amount
 * @property ?array<string, int|string|bool|null> $breakdown Detalle de la liquidación (contiene costos: solo personal autorizado)
 * @property int $amount
 * @property ?Carbon $earned_at
 * @property ?Carbon $paid_at
 * @property ?int $paid_by
 * @property ?string $payment_reference
 * @property ?string $note
 * @property-read Order $order
 * @property-read User $seller
 * @property-read ?User $payer
 */
class SellerCommission extends Model
{
    /** @use HasFactory<SellerCommissionFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /** Atributos que registra la auditoría. Los cambios se hacen desde el dominio con forceFill. */
    protected $fillable = ['status', 'rate', 'base_amount', 'amount', 'paid_at', 'payment_reference', 'note'];

    /** El detalle lleva costos: nunca sale en serializaciones. */
    protected $hidden = ['breakdown'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending', 'basis' => 'sale', 'breakdown' => null, 'rate' => null, 'base_amount' => 0, 'amount' => 0, 'earned_at' => null,
        'paid_at' => null, 'paid_by' => null, 'payment_reference' => null, 'note' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => CommissionStatus::class,
            'rate' => 'decimal:4',
            'basis' => CommissionBasis::class,
            'breakdown' => 'array',
            'base_amount' => 'integer',
            'amount' => 'integer',
            'earned_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
