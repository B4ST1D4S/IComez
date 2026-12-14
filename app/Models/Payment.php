<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\MediaStorage;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Pago registrado sobre un pedido (sección 16). Los manuales requieren evidencia y
 * aprobación de un rol autorizado. Solo se crea/revisa con las acciones RegisterPayment
 * y ReviewPayment (sin asignación masiva).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property PaymentMethod $method
 * @property int $amount
 * @property ?string $reference
 * @property ?string $evidence_path
 * @property PaymentRecordStatus $status
 * @property ?Carbon $paid_at
 * @property ?int $recorded_by
 * @property ?int $reviewed_by
 * @property ?Carbon $reviewed_at
 * @property ?string $review_note
 * @property string $source panel | customer | courier (ADR-018) | supplier (ADR-022)
 * @property-read Order $order
 * @property-read ?User $recorder
 * @property-read ?User $reviewer
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /** Disco privado donde se guardan los comprobantes. */
    public const EVIDENCE_DISK = MediaStorage::PRIVATE_DISK;

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'pending_review', 'source' => 'panel'];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentRecordStatus::class,
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Auditoría: sin campos asignables, se registran los atributos relevantes explícitamente.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['method', 'amount', 'reference', 'status', 'reviewed_by', 'review_note'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /** @return BelongsTo<Order, $this> */
    /** Efectivo que cobró el mensajero y aún no entrega a la tienda (pago por verificar). */
    public function isCashHeldByCourier(): bool
    {
        return $this->source === 'courier'
            && $this->status === PaymentRecordStatus::PendingReview
            && in_array($this->method, [PaymentMethod::Cash, PaymentMethod::CashOnDelivery], true);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
