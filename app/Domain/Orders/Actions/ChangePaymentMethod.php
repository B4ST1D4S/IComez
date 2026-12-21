<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierDispatches;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\User;
use App\Support\PaymentOptions;

/**
 * Cambia cómo va a pagar el cliente (por ejemplo, de transferencia a contra entrega) mientras
 * el pedido tenga saldo. Con contra entrega el mensajero ve que debe cobrar al entregar.
 * Lo puede hacer el equipo (handle) o el cliente desde la tienda mientras su pedido siga
 * en confirmación (byCustomer). Queda en el historial financiero.
 */
class ChangePaymentMethod
{
    public function handle(Order $order, PaymentMethod $method, User $user, ?string $note = null, ?string $name = null): Order
    {
        if (! $user->can('orders.manage')) {
            throw new OrderRuleException('No tienes permiso para cambiar el método de pago.');
        }

        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Completed], true)) {
            throw new OrderRuleException('El pedido ya está cerrado.');
        }

        if (! $method->isOfferedInStore() && $method !== PaymentMethod::Cash) {
            throw new OrderRuleException('Ese método de pago no se puede asignar al pedido.');
        }

        return $this->apply($order, $method, $user, $note, $name);
    }

    /** El cliente cambia el método de su pedido mientras sigue en confirmación (ADR-013). */
    public function byCustomer(Order $order, PaymentMethod $method, ?string $name = null): Order
    {
        if (! $order->acceptsCustomerAdditions()) {
            throw new OrderRuleException("El pedido {$order->code} ya fue confirmado. Escríbenos por WhatsApp para cambiar el pago.");
        }

        if (! $method->isOfferedInStore() || ! app(PaymentOptions::class)->isActive($method)) {
            throw new OrderRuleException('Ese medio de pago no está disponible.');
        }

        if ($method === PaymentMethod::CashOnDelivery && $order->shippingZone?->allows_cash_on_delivery === false) {
            throw new OrderRuleException('En tu zona no tenemos contra entrega.');
        }

        return $this->apply($order, $method, null, 'Cambiado por el cliente desde la tienda', $name);
    }

    private function apply(Order $order, PaymentMethod $method, ?User $user, ?string $note, ?string $name = null): Order
    {
        if ($order->balanceDue() <= 0) {
            throw new OrderRuleException('El pedido ya está pagado.');
        }

        // Medio propio (D-56): solo uno de los activos en Configuración comercial.
        $name = $method === PaymentMethod::Custom ? $name : null;

        if ($method === PaymentMethod::Custom && ! collect(app(PaymentOptions::class)->activeCustom())->contains('name', $name)) {
            throw new OrderRuleException('Ese medio de pago no está disponible.');
        }

        if ($order->payment_method === $method && $order->payment_method_name === $name) {
            return $order;
        }

        $previous = $order->paymentMethodLabel();
        $order->forceFill(['payment_method' => $method, 'payment_method_name' => $name])->save();

        OrderHistory::record($order, 'payment', $order->payment_status->value, $order->payment_status->value, $user,
            'Método de pago: '.$previous.' → '.$order->paymentMethodLabel().(filled($note) ? ' · '.trim((string) $note) : ''));

        // Si con el nuevo método despacha el proveedor, se crea su guía (D-36). Las ya creadas
        // con otro método siguen visibles para que el equipo decida si cancelarlas.
        app(SupplierDispatches::class)->createFor($order);

        return $order;
    }
}
