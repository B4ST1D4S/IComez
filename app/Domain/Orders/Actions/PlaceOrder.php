<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Bonuses\CustomerBonuses;
use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderLineWriter;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierConfirmations;
use App\Domain\Orders\SupplierDispatches;
use App\Domain\Sellers\SellerCommissions;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\SalesChannel;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\PaymentOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crea un pedido de la tienda (ADR-007) o uno registrado en el panel desde WhatsApp,
 * redes o venta directa (ADR-013): estado comercial «Pendiente», financiero
 * «Sin pago». Revalida precios y disponibilidad en la base de datos con las variantes
 * bloqueadas, reserva el stock propio que alcance y copia los datos al pedido.
 * IComez confirma disponibilidad con el proveedor antes de cobrar.
 */
class PlaceOrder
{
    public function __construct(private OrderLineWriter $lines, private SellerCommissions $commissions, private SupplierConfirmations $confirmations, private SupplierDispatches $dispatches, private CustomerBonuses $bonuses) {}

    /**
     * @param  array<int, int>  $items  variante => cantidad
     */
    public function handle(array $items, CheckoutData $data): Order
    {
        if ($items === []) {
            throw new OrderRuleException('Tu pedido está vacío.');
        }

        if (! $data->acceptsDataPolicy) {
            throw new OrderRuleException('Debes autorizar el tratamiento de tus datos para hacer el pedido.');
        }

        $fromPanel = $data->channel !== SalesChannel::Web;
        $recordedBy = $fromPanel ? User::query()->find($data->recordedById) : null;

        if ($fromPanel && ! ($recordedBy?->can('orders.create') ?? false)) {
            throw new OrderRuleException('No tienes permiso para registrar pedidos.');
        }

        // Desde la tienda solo los medios que el administrador dejó activos (Configuración comercial).
        if ($fromPanel ? $data->paymentMethod === PaymentMethod::Gateway : (! $data->paymentMethod->isOfferedInStore() || ! app(PaymentOptions::class)->isActive($data->paymentMethod))) {
            throw new OrderRuleException('Ese método de pago no está disponible.');
        }

        // Medio propio (D-56): debe ser uno de los activos en Configuración comercial.
        if ($data->paymentMethod === PaymentMethod::Custom && ! collect(app(PaymentOptions::class)->activeCustom())->contains('name', $data->paymentMethodName)) {
            throw new OrderRuleException('Ese método de pago no está disponible.');
        }

        if ($data->shippingFeeOverride !== null && (! $fromPanel || $data->shippingFeeOverride < 0)) {
            throw new OrderRuleException('El envío acordado no es válido.');
        }

        $organization = app(CurrentOrganization::class)->getOrFail();

        // En el panel se puede usar una zona inactiva (entregas acordadas por chat).
        $zone = $fromPanel
            ? ShippingZone::query()->find($data->shippingZoneId)
            : ShippingZone::query()->active()->find($data->shippingZoneId);

        if ($zone === null) {
            throw new OrderRuleException('Por ahora no entregamos en esa zona.');
        }

        if ($data->paymentMethod === PaymentMethod::CashOnDelivery && ! $zone->allows_cash_on_delivery) {
            throw new OrderRuleException("En {$zone->name} no tenemos pago contra entrega. Elige transferencia o Nequi.");
        }

        $sellerId = $this->sellerId($data, $organization->id);

        return DB::transaction(function () use ($items, $data, $zone, $organization, $fromPanel, $recordedBy, $sellerId): Order {
            $lines = $this->lines->lockSellableLines($items);

            $customer = $this->customer($data);
            $subtotal = array_sum(array_map(fn (array $line) => (int) $line[0]->price * $line[1], $lines));
            $shippingFee = $data->shippingFeeOverride ?? $zone->feeFor($subtotal);

            $order = new Order;
            $order->forceFill([
                'organization_id' => $organization->id,
                'customer_id' => $customer->id,
                'user_id' => $data->userId,
                'seller_id' => $sellerId,
                'channel' => $data->channel,
                'status' => OrderStatus::Pending,
                'payment_method' => $data->paymentMethod,
                'payment_method_name' => $data->paymentMethod === PaymentMethod::Custom ? $data->paymentMethodName : null,
                'customer_name' => $data->name,
                'customer_phone' => $data->phone,
                'customer_email' => $data->email,
                'shipping_zone_id' => $zone->id,
                'shipping_zone_name' => $zone->name,
                'address' => $data->address,
                'neighborhood' => $data->neighborhood,
                'address_details' => $data->addressDetails,
                'delivery_lat' => $data->location?->lat(),
                'delivery_lng' => $data->location?->lng(),
                'delivery_location_accuracy' => $data->location?->accuracy,
                'customer_notes' => $data->notes,
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'total' => $subtotal + $shippingFee,
                'tracking_token' => Str::random(48),
                'data_consent_at' => now(),
                'data_consent_version' => config('icomez.privacy_policy_version'),
                'ip_address' => $data->ipAddress,
                'user_agent' => $data->userAgent !== null ? Str::limit($data->userAgent, 250, '') : null,
                'placed_at' => now(),
            ])->save();

            $taxTotal = 0;

            foreach ($lines as [$variant, $quantity]) {
                $taxTotal += $this->lines->add($order, $variant, $quantity, (bool) $organization->is_vat_responsible)->tax_amount;
            }

            $order->forceFill(['tax_total' => $taxTotal])->save();

            // Bono de la cuenta (D-55): solo pedidos de la tienda con sesión iniciada; descuenta de los productos.
            if ($data->bonusId !== null) {
                if ($fromPanel || $data->userId === null) {
                    throw new OrderRuleException('Inicia sesión para usar tu bono.');
                }

                $discount = $this->bonuses->redeem($data->bonusId, $customer, $order, $subtotal);
                $order->forceFill(['discount_total' => $discount, 'total' => $subtotal - $discount + $shippingFee])->save();
            }

            $this->commissions->open($order);
            // Siempre se pregunta la existencia al proveedor; lo de stock propio se confirma solo (ADR-018).
            $this->confirmations->requestFor($order);
            // Proveedores que despachan ellos mismos este método de pago: su guía sale sola (D-36).
            $this->dispatches->createFor($order);

            OrderHistory::record($order, 'commercial', null, OrderStatus::Pending->value, $recordedBy, $fromPanel
                ? 'Pedido registrado desde el panel ('.$data->channel->getLabel().')'
                : 'Pedido creado en la tienda web');

            return $order;
        });
    }

    /**
     * Vendedor válido para el pedido: usuario vendedor activo de la organización. Nadie se
     * atribuye su propia compra como cliente.
     */
    private function sellerId(CheckoutData $data, int $organizationId): ?int
    {
        if ($data->sellerId === null || $data->sellerId === $data->userId) {
            return null;
        }

        $seller = User::query()->where('organization_id', $organizationId)->where('is_active', true)->find($data->sellerId);

        return $seller?->hasRole('seller') ? $seller->id : null;
    }

    /** Cliente identificado por su celular; se crea si no existe. No sobrescribe el nombre guardado. */
    private function customer(CheckoutData $data): Customer
    {
        // Con sesión iniciada, el pedido va al cliente de la cuenta.
        $accountCustomerId = $data->userId !== null ? User::query()->whereKey($data->userId)->value('customer_id') : null;
        $customer = $accountCustomerId !== null
            ? Customer::query()->whereKey($accountCustomerId)->lockForUpdate()->first()
            : Customer::query()->where('phone', $data->phone)->lockForUpdate()->first();

        if ($customer === null) {
            return Customer::query()->create([
                'name' => $data->name,
                'phone' => $data->phone,
                'email' => $data->email,
                'data_consent_at' => now(),
                'data_consent_version' => config('icomez.privacy_policy_version'),
            ]);
        }

        $customer->forceFill([
            'email' => $customer->email ?? $data->email,
            'data_consent_at' => now(),
            'data_consent_version' => config('icomez.privacy_policy_version'),
        ])->save();

        return $customer;
    }
}
