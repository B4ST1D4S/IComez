<?php

namespace App\Domain\Deliveries\Actions;

use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Autoriza al mensajero a entregar un pedido con saldo pendiente (crédito, cliente conocido…).
 * Solo el personal con permiso de aprobar pagos; queda registrado quién, cuándo y por qué.
 * Sin esta autorización el mensajero no puede entregar sin registrar el cobro.
 * Contra entrega nunca se autoriza: el mensajero siempre cobra.
 */
class AuthorizeUnpaidDelivery
{
    public function handle(Delivery $delivery, User $by, string $note): Delivery
    {
        if (! $by->can('payments.approve')) {
            throw new OrderRuleException('No tienes permiso para autorizar entregas sin pago.');
        }

        $note = trim($note);

        if (mb_strlen($note) < 5) {
            throw new OrderRuleException('Escribe el motivo de la autorización (por ejemplo, crédito acordado con el cliente).');
        }

        return DB::transaction(function () use ($delivery, $by, $note): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $order = $locked->order;

            if ($locked->status === DeliveryStatus::Delivered) {
                throw new OrderRuleException('Esta entrega ya se realizó.');
            }

            if ($order->payment_method === PaymentMethod::CashOnDelivery) {
                throw new OrderRuleException('En contra entrega el mensajero siempre cobra; cambia el medio de pago si acordaste otra cosa.');
            }

            if ($order->balanceToCollect() === 0) {
                throw new OrderRuleException('Este pedido no tiene saldo por cobrar.');
            }

            $locked->forceFill([
                'unpaid_authorized_by' => $by->id,
                'unpaid_authorized_at' => now(),
                'unpaid_authorization_note' => mb_substr($note, 0, 250),
            ])->save();

            OrderHistory::record($order, 'logistics', $order->logistics_status->value, $order->logistics_status->value, $by, 'Autorizó entregar sin pago: '.mb_substr($note, 0, 200));

            return $locked;
        });
    }
}
