<?php

namespace App\Models;

use App\Domain\Deliveries\RouteProgress;
use App\Enums\DeliveryStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\MediaStorage;
use Database\Factories\DeliveryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Entrega local de un pedido con mensajero (ADR-014). Solo se modifica con las acciones
 * de App\Domain\Deliveries (sin asignación masiva). Las coordenadas exactas son internas:
 * el cliente solo ve el porcentaje del recorrido y la hora estimada.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $courier_id
 * @property ?int $assigned_by
 * @property DeliveryStatus $status
 * @property ?int $estimated_minutes
 * @property ?Carbon $location_consent_at
 * @property ?Carbon $started_at
 * @property ?string $origin_lat
 * @property ?string $origin_lng
 * @property ?string $destination_lat
 * @property ?string $destination_lng
 * @property ?Carbon $destination_shared_at
 * @property ?string $last_lat
 * @property ?string $last_lng
 * @property ?int $last_accuracy
 * @property ?Carbon $last_located_at
 * @property int $progress
 * @property ?Carbon $delivered_at
 * @property ?string $delivered_lat
 * @property ?string $delivered_lng
 * @property ?string $recipient_name
 * @property ?string $photo_path
 * @property ?string $signature_path
 * @property ?string $issue_note
 * @property ?int $unpaid_authorized_by Personal que autorizó entregar con saldo pendiente
 * @property ?Carbon $unpaid_authorized_at
 * @property ?string $unpaid_authorization_note
 * @property-read Order $order
 * @property-read User $courier
 * @property-read ?User $assigner
 */
class Delivery extends Model
{
    /** @use HasFactory<DeliveryFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /** Disco privado para fotos y firmas de entrega. */
    public const PROOF_DISK = MediaStorage::PRIVATE_DISK;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'assigned', 'progress' => 0, 'cash_collected' => null];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'estimated_minutes' => 'integer',
            'progress' => 'integer',
            'last_accuracy' => 'integer',
            'location_consent_at' => 'datetime',
            'started_at' => 'datetime',
            'destination_shared_at' => 'datetime',
            'last_located_at' => 'datetime',
            'delivered_at' => 'datetime',
            'unpaid_authorized_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['courier_id', 'status', 'estimated_minutes', 'started_at', 'delivered_at', 'recipient_name', 'issue_note'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** @return HasMany<DeliveryPosition, $this> */
    public function positions(): HasMany
    {
        return $this->hasMany(DeliveryPosition::class);
    }

    /** Porcentaje del recorrido en este momento (incluye el avance por tiempo). */
    public function currentProgress(): int
    {
        return RouteProgress::for($this);
    }

    /** Hora estimada de llegada, si el mensajero ya salió. */
    public function estimatedArrival(): ?Carbon
    {
        return RouteProgress::estimatedArrival($this);
    }

    public function hasOrigin(): bool
    {
        return $this->origin_lat !== null && $this->origin_lng !== null;
    }

    public function hasDestination(): bool
    {
        return $this->destination_lat !== null && $this->destination_lng !== null;
    }
}
