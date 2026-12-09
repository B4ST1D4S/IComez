<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderRuleException;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Registra un pago manual (transferencia, Nequi, efectivo, contra entrega) en estado
 * «Por verificar». No cambia el estado financiero: eso ocurre al aprobarlo (ReviewPayment).
 * Las transferencias exigen comprobante o referencia (sección 16).
 */
class RegisterPayment
{
    public function handle(
        Order $order,
        PaymentMethod $method,
        int $amount,
        User $user,
        ?string $reference = null,
        ?string $evidencePath = null,
        ?CarbonInterface $paidAt = null,
    ): Payment {
        if (! $user->can('payments.register')) {
            throw new OrderRuleException('No tienes permiso para registrar pagos.');
        }

        if ($order->status === OrderStatus::Cancelled) {
            throw new OrderRuleException('El pedido está cancelado.');
        }

        if ($method === PaymentMethod::Gateway) {
            throw new OrderRuleException('Los pagos con pasarela llegan solo por su confirmación validada.');
        }

        if ($amount <= 0) {
            throw new OrderRuleException('El valor del pago debe ser mayor que cero.');
        }

        if ($amount > $order->balanceDue()) {
            throw new OrderRuleException('El valor supera el saldo pendiente del pedido ($'.number_format($order->balanceDue(), 0, ',', '.').').');
        }

        // Evita registrar dos veces el mismo pago: lo que está por aprobar ya cuenta.
        if ($amount > $order->balanceToCollect()) {
            throw new OrderRuleException($order->pendingReviewTotal() > 0
                ? 'Ya hay pagos por aprobar por $'.number_format($order->pendingReviewTotal(), 0, ',', '.').'. Apruébalos o recházalos en la pestaña «Pagos» antes de registrar otro.'
                : 'El valor supera el saldo pendiente del pedido.');
        }

        // El contra entrega lo cobra el mensajero al entregar; antes de eso no hay dinero que registrar.
        if ($method === PaymentMethod::CashOnDelivery && $order->logistics_status !== LogisticsStatus::Delivered) {
            throw new OrderRuleException('El contra entrega se cobra al entregar: lo registra el mensajero. Si el cliente pagará así, usa «Cambiar método de pago».');
        }

        if ($method === PaymentMethod::BankTransfer && blank($evidencePath) && blank($reference)) {
            throw new OrderRuleException('Adjunta el comprobante o escribe la referencia de la transferencia.');
        }

        $payment = new Payment;
        $payment->forceFill([
            'organization_id' => $order->organization_id,
            'order_id' => $order->id,
            'method' => $method,
            'amount' => $amount,
            'reference' => $reference,
            'evidence_path' => $evidencePath,
            'paid_at' => $paidAt ?? now(),
            'recorded_by' => $user->id,
        ])->save();

        return $payment;
    }
}
