<?php

namespace App\Models;

use App\Enums\BonusStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVisibleCode;
use Database\Factories\CustomerBonusFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bono de descuento de un cliente con cuenta (D-55). Valor fijo en pesos; se descuenta de los
 * productos (nunca del envío) al pedir en la tienda con sesión iniciada.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property int $customer_id
 * @property int $amount
 * @property ?int $min_purchase
 * @property ?Carbon $expires_at
 * @property ?string $reason
 * @property BonusStatus $status
 * @property ?int $order_id
 * @property ?Carbon $used_at
 * @property ?Carbon $cancelled_at
 * @property ?int $created_by
 * @property-read Customer $customer
 * @property-read ?Order $order
 * @property-read ?User $creator
 */
class CustomerBonus extends Model
{
    /** @use HasFactory<CustomerBonusFactory> */
    use Auditable, BelongsToOrganization, HasFactory, HasVisibleCode;

    protected $guarded = ['id', 'organization_id', 'code'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'available'];

    public static function codePrefix(): string
    {
        return 'BONO';
    }

    public static function codeDigits(): int
    {
        return 5;
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'min_purchase' => 'integer',
            'expires_at' => 'datetime',
            'status' => BonusStatus::class,
            'used_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Disponibles y sin vencer. */
    public function scopeUsable(Builder $query): void
    {
        $query->where('status', BonusStatus::Available->value)
            ->where(fn (Builder $date) => $date->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isExpired(): bool
    {
        return $this->status === BonusStatus::Available && $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Se puede usar en una compra de este valor en productos. */
    public function appliesTo(int $subtotal): bool
    {
        return $this->status === BonusStatus::Available && ! $this->isExpired() && $subtotal >= (int) $this->min_purchase;
    }

    /** Descuento real: nunca más que los productos. */
    public function discountFor(int $subtotal): int
    {
        return min($this->amount, max(0, $subtotal));
    }

    /** Estado para mostrar: «Vencido» si está disponible pero pasó la fecha. */
    public function displayStatus(): string
    {
        return $this->isExpired() ? 'Vencido' : $this->status->getLabel();
    }
}
