<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * El cliente sube su comprobante de transferencia o Nequi desde la página de seguimiento
 * (ADR-018). Queda «Por verificar»: el estado financiero solo cambia cuando el equipo lo
 * aprueba (ReviewPayment). Solo después de confirmado el pedido, nunca antes (ADR-007).
 */
class SubmitPaymentProof
{
    public const MAX_KILOBYTES = 5120;

    private const MAX_PENDING = 3;

    public function handle(Order $order, UploadedFile $file, ?string $reference = null): Payment
    {
        $mime = (string) $file->getMimeType();

        if (! str_starts_with($mime, 'image/') && $mime !== 'application/pdf') {
            throw new OrderRuleException('El comprobante debe ser una foto o un PDF.');
        }

        if ($file->getSize() > self::MAX_KILOBYTES * 1024) {
            throw new OrderRuleException('El comprobante pesa más de 5 MB.');
        }

        return DB::transaction(function () use ($order, $file, $reference): Payment {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [OrderStatus::Confirmed, OrderStatus::InProgress], true)) {
                throw new OrderRuleException('Podrás enviar el comprobante cuando confirmemos tu pedido.');
            }

            if ($locked->payment_method !== PaymentMethod::BankTransfer) {
                throw new OrderRuleException('Este pedido no se paga por transferencia.');
            }

            if ($locked->balanceDue() <= 0) {
                throw new OrderRuleException('Tu pedido ya está pagado.');
            }

            $pending = Payment::query()->where('order_id', $locked->id)->where('source', 'customer')
                ->where('status', PaymentRecordStatus::PendingReview->value)->count();

            if ($pending >= self::MAX_PENDING) {
                throw new OrderRuleException('Ya recibimos tus comprobantes; los estamos revisando.');
            }

            $path = $file->storeAs('payment-evidence/'.$locked->id, 'cliente-'.Str::random(20).'.'.($file->guessExtension() ?: 'jpg'), Payment::EVIDENCE_DISK);

            $payment = new Payment;
            $payment->forceFill([
                'organization_id' => $locked->organization_id,
                'order_id' => $locked->id,
                'method' => PaymentMethod::BankTransfer,
                'amount' => $locked->balanceDue(),
                'reference' => filled($reference) ? Str::limit(trim((string) $reference), 80, '') : null,
                'evidence_path' => $path,
                'paid_at' => now(),
                'recorded_by' => null,
                'source' => 'customer',
            ])->save();

            OrderHistory::record($locked, 'payment', $locked->payment_status->value, $locked->payment_status->value, null, 'El cliente envió su comprobante desde el seguimiento');

            return $payment;
        });
    }
}
