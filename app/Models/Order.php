<?php

namespace App\Models;

use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Enums\SupplierDispatchStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVisibleCode;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Pedido (código PED-AAAA-NNNNNN) con estados comercial, financiero y logístico
 * independientes (sección 15.1). Los estados solo cambian con las acciones de
 * App\Domain\Orders, que validan transiciones y dejan historial.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property int $customer_id
 * @property ?int $user_id
 * @property ?int $seller_id Vendedor al que se atribuye (ADR-017)
 * @property SalesChannel $channel
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property LogisticsStatus $logistics_status
 * @property PaymentMethod $payment_method
 * @property ?string $payment_method_name Nombre del medio propio (D-56), p. ej. «Sistema de separado»
 * @property string $customer_name
 * @property string $customer_phone
 * @property ?string $customer_email
 * @property ?int $shipping_zone_id
 * @property string $shipping_zone_name
 * @property string $address
 * @property ?string $neighborhood
 * @property ?string $delivery_lat Ubicación que el cliente compartió al pedir (D-37)
 * @property ?string $delivery_lng
 * @property ?int $delivery_location_accuracy Margen del GPS en metros
 * @property ?string $address_details
 * @property ?string $customer_notes
 * @property ?string $internal_notes
 * @property int $subtotal
 * @property int $discount_total
 * @property int $shipping_fee
 * @property ?int $shipping_cost Costo real de mensajería que pagó la tienda (nunca visible al cliente ni al vendedor)
 * @property int $tax_total
 * @property int $total
 * @property string $tracking_token
 * @property ?Carbon $data_consent_at
 * @property ?string $data_consent_version
 * @property Carbon $placed_at
 * @property ?Carbon $confirmed_at
 * @property ?Carbon $completed_at
 * @property ?Carbon $cancelled_at
 * @property ?string $cancellation_reason
 * @property-read Organization $organization
 * @property-read Customer $customer
 * @property-read Collection<int, OrderItem> $items
 * @property-read ?Delivery $delivery
 * @property-read ?User $seller
 * @property-read ?SellerCommission $commission
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, OrderStatusChange> $statusChanges
 */
#[Fillable(['internal_notes'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use Auditable, BelongsToOrganization, HasFactory, HasVisibleCode;

    /** @return HasMany<SupplierDispatch, $this> Guías de los proveedores que despachan ellos mismos (D-36). */
    public function supplierDispatches(): HasMany
    {
        return $this->hasMany(SupplierDispatch::class);
    }

    public static function codePrefix(): string
    {
        return 'PED';
    }

    public static function codeDigits(): int
    {
        return 6;
    }

    public static function codeIsYearly(): bool
    {
        return true;
    }

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'channel' => 'web', 'status' => 'pending', 'payment_status' => 'unpaid',
        'logistics_status' => 'pending_dispatch', 'seller_id' => null, 'discount_total' => 0, 'shipping_fee' => 0, 'tax_total' => 0,
    ];

    /** El token de seguimiento es un secreto: nunca sale en serializaciones. */
    protected $hidden = ['tracking_token', 'ip_address', 'user_agent', 'shipping_cost'];

    protected function casts(): array
    {
        return [
            'channel' => SalesChannel::class,
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'logistics_status' => LogisticsStatus::class,
            'payment_method' => PaymentMethod::class,
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'shipping_fee' => 'integer',
            'shipping_cost' => 'integer',
            'tax_total' => 'integer',
            'total' => 'integer',
            'data_consent_at' => 'datetime',
            'placed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'delivery_lat' => 'decimal:6',
            'delivery_lng' => 'decimal:6',
            'delivery_location_accuracy' => 'integer',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return HasMany<SupplierConfirmation, $this> Consultas de existencia al proveedor (ADR-018). */
    public function supplierConfirmations(): HasMany
    {
        return $this->hasMany(SupplierConfirmation::class);
    }

    /** @return HasMany<Shipment, $this> Guías de envío y devolución (ADR-018). */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->latest('shipped_at');
    }

    /** @return HasOne<SellerCommission, $this> */
    public function commission(): HasOne
    {
        return $this->hasOne(SellerCommission::class);
    }

    /** @return BelongsTo<ShippingZone, $this> */
    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest();
    }

    /** @return HasMany<OrderStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(OrderStatusChange::class)->orderBy('created_at')->orderBy('id');
    }

    /** Valor ya aprobado en pagos. */
    public function approvedPaymentsTotal(): int
    {
        return (int) $this->payments()->where('status', 'approved')->sum('amount');
    }

    /** Cómo paga el cliente, con el nombre del medio propio si aplica (D-56). */
    public function paymentMethodLabel(): string
    {
        return $this->payment_method === PaymentMethod::Custom && filled($this->payment_method_name)
            ? (string) $this->payment_method_name
            : $this->payment_method->getLabel();
    }

    public function balanceDue(): int
    {
        return max(0, $this->total - $this->approvedPaymentsTotal());
    }

    /** Pagos registrados (por el equipo o el cliente) que aún falta aprobar. */
    public function pendingReviewTotal(): int
    {
        return (int) $this->payments()->where('status', 'pending_review')->sum('amount');
    }

    /**
     * Lo que el mensajero debe cobrar al entregar (ADR-018): el saldo sin aprobar menos lo
     * que ya está registrado y por aprobar, para que nunca se registre dos veces el mismo pago.
     */
    /** El cliente compartió el punto exacto de entrega al pedir. */
    public function hasDeliveryLocation(): bool
    {
        return $this->delivery_lat !== null && $this->delivery_lng !== null;
    }

    /** Enlace de Google Maps al punto de entrega, o null si no lo compartió. */
    public function deliveryMapUrl(): ?string
    {
        return $this->hasDeliveryLocation() ? 'https://www.google.com/maps?q='.$this->delivery_lat.','.$this->delivery_lng : null;
    }

    public function balanceToCollect(): int
    {
        return max(0, $this->balanceDue() - $this->pendingReviewTotal());
    }

    /**
     * El pago está registrado pero falta aprobarlo: el mensajero no lo da por pagado ni lo
     * vuelve a cobrar; espera la aprobación de la tienda.
     */
    public function awaitingPaymentApproval(): bool
    {
        return $this->balanceDue() > 0 && $this->balanceToCollect() === 0;
    }

    /**
     * «Pedido vivo» (ADR-013): el cliente puede sumar productos desde la tienda mientras
     * el pedido web siga pendiente de confirmación y sin pagos.
     */
    public function acceptsCustomerAdditions(): bool
    {
        return $this->channel === SalesChannel::Web
            && $this->status === OrderStatus::Pending
            && $this->payment_status === PaymentStatus::Unpaid;
    }

    /** @return HasOne<Delivery, $this> */
    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    /**
     * Porcentaje del proceso completo para la barra del cliente: cada paso suma y, en
     * reparto, avanza con el recorrido del mensajero (ADR-014).
     */
    public function trackingProgress(): int
    {
        $route = $this->delivery?->currentProgress();

        return match ($this->trackingStep()) {
            0 => 10,
            1 => 25,
            2 => 45,
            3 => 55 + intdiv(40 * ($route ?? 0), 100),
            default => 100,
        };
    }

    /** Pasos que ve el cliente en su página de seguimiento. */
    public const TRACKING_STEPS = ['Recibido', 'Confirmado', 'En preparación', 'En camino', 'Entregado'];

    /**
     * Paso actual (índice de TRACKING_STEPS) según el estado comercial y el logístico,
     * que el equipo cambia en el panel.
     */
    public function trackingStep(): int
    {
        // Si un proveedor despacha todo el pedido, el cliente ve el avance de su guía sin esperar
        // a que IComez mueva la logística (D-44).
        $supplierStep = $this->wholeOrderSupplierStep();

        return match (true) {
            $this->logistics_status === LogisticsStatus::Delivered || $this->status === OrderStatus::Completed || $supplierStep === 4 => 4,
            in_array($this->logistics_status, [LogisticsStatus::Dispatched, LogisticsStatus::InTransit, LogisticsStatus::OutForDelivery, LogisticsStatus::Incident], true) || $supplierStep === 3 => 3,
            $this->logistics_status === LogisticsStatus::Preparing || $this->status === OrderStatus::InProgress => 2,
            $this->status === OrderStatus::Confirmed => 1,
            default => 0,
        };
    }

    /** Paso del seguimiento según la guía del proveedor que cubre todo el pedido (null si no hay). */
    private function wholeOrderSupplierStep(): ?int
    {
        if (! $this->exists || $this->status === OrderStatus::Cancelled) {
            return null;
        }

        $itemCount = $this->items()->count();
        $guide = $this->supplierDispatches()->whereNot('status', 'cancelled')->get(['status', 'items', 'dispatched_at'])
            ->first(fn (SupplierDispatch $dispatch) => count($dispatch->items) === $itemCount);

        return match ($guide?->status) {
            SupplierDispatchStatus::Delivered => 4,
            SupplierDispatchStatus::Dispatched => 3,
            // Novedad con el paquete ya en la calle; antes de salir sigue «en preparación».
            SupplierDispatchStatus::Incident => $guide->dispatched_at !== null ? 3 : null,
            default => null,
        };
    }

    /** Ruta pública de seguimiento (con token secreto). */
    public function trackingUrl(): string
    {
        return route('store.tracking', $this->tracking_token);
    }
}
