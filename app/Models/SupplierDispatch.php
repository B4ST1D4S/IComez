<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\SupplierDispatchStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVisibleCode;
use Database\Factories\SupplierDispatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Guía de despacho del proveedor (D-36). Código GUIA-2026-000001. Se crea sola al hacer un
 * pedido cuyo método de pago el proveedor despacha él mismo (p. ej. contra entrega). El
 * estado solo cambia con App\Domain\Orders\SupplierDispatches.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property int $order_id
 * @property int $supplier_id
 * @property ?int $courier_contact_id Mensajero asignado (contacto del proveedor, D-47)
 * @property ?Carbon $courier_sent_at
 * @property PaymentMethod $payment_method
 * @property SupplierDispatchStatus $status
 * @property list<array{order_item_id: int, product_id: ?int, reference: string, name: string, quantity: int, unit_price: int, line_total: int, unit_cost: int}> $items
 * @property string $city
 * @property string $customer_name
 * @property string $customer_phone
 * @property string $address
 * @property ?string $neighborhood
 * @property ?string $notes
 * @property string $company_name
 * @property ?string $company_phone
 * @property int $amount_to_collect
 * @property int $shipping_charged
 * @property int $products_cost
 * @property int $delivery_fee
 * @property string $delivery_fee_source zone (tarifa de la zona) | general | manual (corregido con nota)
 * @property ?Carbon $sent_at
 * @property ?Carbon $email_sent_at
 * @property ?Carbon $whatsapp_sent_at
 * @property ?Carbon $accepted_at
 * @property ?Carbon $dispatched_at
 * @property ?Carbon $delivered_at
 * @property ?Carbon $returned_at
 * @property ?string $last_note
 * @property ?int $payment_id
 * @property ?Carbon $settled_at
 * @property ?Carbon $payment_reported_at El proveedor avisó que ya transfirió (falta que IComez confirme)
 * @property ?string $payment_report_note
 * @property ?string $settlement_reference
 * @property ?int $settled_by
 * @property ?list<array{at: string, from: ?string, to: string, by: ?string, via: string, note: ?string}> $history
 * @property-read Order $order
 * @property-read Supplier $supplier
 * @property-read ?SupplierContact $courier
 * @property-read ?Payment $payment
 */
class SupplierDispatch extends Model
{
    /** @use HasFactory<SupplierDispatchFactory> */
    use BelongsToOrganization, HasFactory, HasVisibleCode;

    protected $guarded = ['id', 'organization_id', 'code', 'status', 'history', 'settled_at', 'settled_by', 'payment_id', 'payment_reported_at', 'payment_report_note', 'courier_contact_id', 'courier_sent_at'];

    public static function codePrefix(): string
    {
        return 'GUIA';
    }

    public static function codeDigits(): int
    {
        return 6;
    }

    public static function codeIsYearly(): bool
    {
        return true;
    }

    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'status' => SupplierDispatchStatus::class,
            'items' => 'array',
            'history' => 'array',
            'amount_to_collect' => 'integer',
            'shipping_charged' => 'integer',
            'products_cost' => 'integer',
            'delivery_fee' => 'integer',
            'sent_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'whatsapp_sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'returned_at' => 'datetime',
            'settled_at' => 'datetime',
            'payment_reported_at' => 'datetime',
            'courier_sent_at' => 'datetime',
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

    /** @return BelongsTo<SupplierContact, $this> */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(SupplierContact::class, 'courier_contact_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Lo que el proveedor le debe transferir a IComez: cobrado − costo − su domicilio. */
    public function amountForIcomez(): int
    {
        return $this->amount_to_collect - $this->products_cost - $this->delivery_fee;
    }

    /** Ganancia de IComez en esta guía (sin IVA ni gastos: cobrado − costo − domicilio). */
    /**
     * Estados a los que puede pasar esta guía. Una novedad antes de salir no puede «devolverse»
     * ni «entregarse» como si hubiera salido; una ya despachada no vuelve a aceptarse.
     *
     * @return list<SupplierDispatchStatus>
     */
    public function nextStates(): array
    {
        $states = $this->status->transitions();

        if ($this->status !== SupplierDispatchStatus::Incident) {
            return $states;
        }

        $wasDispatched = $this->dispatched_at !== null;
        $allowed = $wasDispatched
            ? [SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered, SupplierDispatchStatus::Returned]
            : [SupplierDispatchStatus::Accepted, SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Rejected, SupplierDispatchStatus::Cancelled];

        return array_values(array_filter($states, fn (SupplierDispatchStatus $state) => in_array($state, $allowed, true)));
    }

    /**
     * Envío que pagó el cliente menos el domicilio del proveedor: 0 = neutro, negativo = sale
     * de la ganancia, positivo = queda a favor de IComez.
     */
    public function shippingDifference(): int
    {
        return $this->shipping_charged - $this->delivery_fee;
    }

    /** De dónde salió el domicilio, en palabras. */
    public function deliveryFeeSourceLabel(): string
    {
        return match ($this->delivery_fee_source) {
            'zone' => 'Tarifa de la zona',
            'manual' => 'Corregido a mano',
            default => 'Domicilio general',
        };
    }

    public function profit(): int
    {
        return $this->amountForIcomez();
    }

    /** Entregada y cobrada por el proveedor, pero todavía no le ha pagado a IComez. */
    public function awaitsSettlement(): bool
    {
        return $this->status === SupplierDispatchStatus::Delivered && $this->settled_at === null;
    }

    public function units(): int
    {
        return (int) array_sum(array_column($this->items, 'quantity'));
    }
}
