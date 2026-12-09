<?php

namespace App\Models;

use App\Enums\SupplierConfirmationStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SupplierConfirmationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Consulta de existencia al proveedor por un pedido (ADR-018). El proveedor responde por
 * un enlace secreto (sin cuenta) o el equipo registra la respuesta en el panel. Al
 * proveedor solo se le muestran referencias y cantidades: ni precios de venta ni datos
 * del cliente.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $supplier_id
 * @property string $token
 * @property SupplierConfirmationStatus $status
 * @property list<array{order_item_id: int, name: string, reference: ?string, quantity: int, available: ?bool}> $items
 * @property Carbon $requested_at
 * @property Carbon $expires_at
 * @property ?Carbon $responded_at
 * @property ?string $responded_via
 * @property ?int $responded_by
 * @property ?string $response_note
 * @property-read Order $order
 * @property-read Supplier $supplier
 */
class SupplierConfirmation extends Model
{
    /** @use HasFactory<SupplierConfirmationFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /** Atributos que registra la auditoría (los cambios los hace el dominio con forceFill). */
    protected $fillable = ['status', 'items', 'responded_at', 'responded_via', 'response_note'];

    /** El enlace es un secreto: nunca sale en serializaciones. */
    protected $hidden = ['token', 'responder_ip'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'responded_at' => null, 'responded_via' => null, 'responded_by' => null, 'response_note' => null, 'responder_ip' => null];

    protected function casts(): array
    {
        return [
            'status' => SupplierConfirmationStatus::class,
            'items' => 'array',
            'requested_at' => 'datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function publicUrl(): string
    {
        return route('supplier.confirmation', ['token' => $this->token]);
    }
}
