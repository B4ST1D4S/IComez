<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderAutoCompletion;
use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Aprueba o rechaza un pago por verificar. Al aprobar, recalcula el estado financiero
 * del pedido a partir de la suma de pagos aprobados y lo deja en el historial.
 */
class ReviewPayment
{
    public function handle(Payment $payment, bool $approve, User $user, ?string $note = null): Payment
    {
        if (! $user->can('payments.approve')) {
            throw new OrderRuleException('No tienes permiso para aprobar pagos.');
        }

        if (! $approve && blank($note)) {
            throw new OrderRuleException('Indica por qué se rechaza el pago.');
        }

        return DB::transaction(function () use ($payment, $approve, $user, $note): Payment {
            /** @var Order $order */
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentRecordStatus::PendingReview) {
                throw new OrderRuleException('Este pago ya fue revisado.');
            }

            if ($approve && $order->approvedPaymentsTotal() + $locked->amount > $order->total) {
                throw new OrderRuleException('Con este pago se supera el total del pedido.');
            }

            $locked->forceFill([
                'status' => $approve ? PaymentRecordStatus::Approved : PaymentRecordStatus::Rejected,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            if ($approve) {
                $previous = $order->payment_status;
                $next = PaymentStatus::fromAmounts($order->approvedPaymentsTotal(), $order->total);

                if ($next !== $previous) {
                    $order->forceFill(['payment_status' => $next])->save();
                    OrderHistory::record($order, 'payment', $previous->value, $next->value, $user, 'Pago aprobado por $'.number_format($locked->amount, 0, ',', '.'));
                }
            }

            if ($approve) {
                app(OrderAutoCompletion::class)->attempt($order, $user);
            }

            $payment->setRawAttributes($locked->getAttributes(), true);

            return $payment;
        });
    }
}
