<?php

namespace App\Domain\Deliveries\Actions;

use App\Domain\Deliveries\Coordinates;
use App\Domain\Deliveries\DeliveryLogistics;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Enums\LogisticsStatus;
use App\Enums\PaymentMethod;
use App\Models\Delivery;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Prueba de entrega (ADR-014): foto del paquete entregado, firma de quien recibe y su
 * nombre. Ambas se guardan en almacenamiento privado; el pedido pasa a «Entregado».
 * Pago (ADR-018): si el pedido tiene saldo y el equipo no lo ha registrado, el mensajero
 * registra lo que cobró (efectivo, o transferencia/Nequi con foto del comprobante): queda
 * «Por verificar» a su nombre hasta que el equipo lo aprueba (el efectivo queda «por recibir
 * del mensajero»). Solo entrega sin cobrar si el personal lo autorizó en el panel
 * (AuthorizeUnpaidDelivery): la autorización se lee de la base de datos, nunca del navegador.
 */
class CompleteDelivery
{
    private const MAX_SIGNATURE_BYTES = 400_000;

    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    public function __construct(private DeliveryLogistics $logistics) {}

    /** Métodos con los que el mensajero puede registrar un cobro. */
    public const COLLECTABLE_METHODS = [PaymentMethod::Cash, PaymentMethod::BankTransfer];

    private const MAX_PROOF_KILOBYTES = 8192;

    /**
     * @param  string  $signaturePng  Imagen PNG de la firma (bytes).
     * @param  ?int  $collectedAmount  Lo que cobró el mensajero (null si no cobró).
     * @param  ?PaymentMethod  $collectedMethod  Efectivo o transferencia/Nequi.
     * @param  ?UploadedFile  $paymentProof  Comprobante (obligatorio en transferencia).
     */
    public function handle(
        Delivery $delivery,
        User $courier,
        string $recipientName,
        UploadedFile $photo,
        string $signaturePng,
        ?Coordinates $at = null,
        ?int $collectedAmount = null,
        ?PaymentMethod $collectedMethod = null,
        ?UploadedFile $paymentProof = null,
        bool $deliverWithoutPayment = false,
    ): Delivery {
        $recipientName = trim($recipientName);

        if ($delivery->courier_id !== $courier->id) {
            throw new OrderRuleException('Esta entrega no está asignada a ti.');
        }

        if (mb_strlen($recipientName) < 3) {
            throw new OrderRuleException('Escribe el nombre de quien recibe.');
        }

        if (strlen($signaturePng) < 100 || strlen($signaturePng) > self::MAX_SIGNATURE_BYTES || ! str_starts_with($signaturePng, self::PNG_SIGNATURE)) {
            throw new OrderRuleException('Falta la firma de quien recibe.');
        }

        if (! str_starts_with((string) $photo->getMimeType(), 'image/')) {
            throw new OrderRuleException('La foto de la entrega debe ser una imagen.');
        }

        return DB::transaction(function () use ($delivery, $courier, $recipientName, $photo, $signaturePng, $at, $collectedAmount, $collectedMethod, $paymentProof, $deliverWithoutPayment): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(DeliveryStatus::Delivered) || $locked->status === DeliveryStatus::Assigned) {
                throw new OrderRuleException('Primero inicia la entrega.');
            }

            $order = $locked->order;
            $balance = $order->balanceToCollect();
            $note = 'Entregado a '.mb_substr($recipientName, 0, 120).' (con foto y firma)';
            $collects = $balance > 0 && ($collectedAmount ?? 0) > 0;
            $method = $collectedMethod ?? PaymentMethod::Cash;

            // El pago se valida antes de guardar archivos: si falla, no queda nada a medias.
            if ($order->awaitingPaymentApproval()) {
                throw new OrderRuleException('El pago está registrado pero la tienda aún no lo aprueba. Espera la aprobación para entregar.');
            }

            if ($balance > 0 && ! $collects) {
                if ($order->payment_method === PaymentMethod::CashOnDelivery) {
                    throw new OrderRuleException('Escribe cuánto cobraste.');
                }

                if ($locked->unpaid_authorized_at === null) {
                    throw new OrderRuleException('El pago de este pedido no está registrado y la tienda no ha autorizado entregarlo sin pago. Registra cómo te pagó el cliente o pide la autorización antes de entregar.');
                }

                if (! $deliverWithoutPayment) {
                    throw new OrderRuleException('Elige cómo pagó el cliente o marca «No pagó (autorizado por la tienda)».');
                }

                $note .= ' · SIN PAGO (autorizado por la tienda)';
            }

            if ($collects) {
                if (! in_array($method, self::COLLECTABLE_METHODS, true)) {
                    throw new OrderRuleException('Elige cómo te pagó el cliente.');
                }

                if ($collectedAmount > $balance) {
                    throw new OrderRuleException('El valor cobrado supera lo que debe el cliente ($'.number_format($balance, 0, ',', '.').').');
                }

                if ($method === PaymentMethod::BankTransfer && $paymentProof === null) {
                    throw new OrderRuleException('Toma la foto del comprobante de la transferencia o Nequi.');
                }

                if ($paymentProof !== null && ! $this->isValidProof($paymentProof)) {
                    throw new OrderRuleException('El comprobante debe ser una foto o un PDF de máximo 8 MB.');
                }
            }

            $folder = 'deliveries/'.$locked->order_id;
            $photoPath = $photo->storeAs($folder, 'foto-'.Str::random(20).'.'.($photo->guessExtension() ?: 'jpg'), Delivery::PROOF_DISK);
            $signaturePath = $folder.'/firma-'.Str::random(20).'.png';
            Storage::disk(Delivery::PROOF_DISK)->put($signaturePath, $signaturePng);

            $locked->photo_path = $photoPath !== false ? $photoPath : null;
            $locked->signature_path = $signaturePath;
            $locked->status = DeliveryStatus::Delivered;
            $locked->recipient_name = mb_substr($recipientName, 0, 120);
            $locked->delivered_at = now();
            $locked->progress = 100;

            if ($at !== null && $at->isPrecise() && $locked->location_consent_at !== null) {
                $locked->delivered_lat = $at->lat();
                $locked->delivered_lng = $at->lng();
            }

            if ($collects) {
                $isCash = $method === PaymentMethod::Cash;
                $evidence = $paymentProof?->storeAs('payment-evidence/'.$order->id, 'mensajero-'.Str::random(20).'.'.($paymentProof->guessExtension() ?: 'jpg'), Payment::EVIDENCE_DISK);

                $locked->cash_collected = $isCash ? $collectedAmount : null;
                $payment = new Payment;
                $payment->forceFill([
                    'organization_id' => $order->organization_id,
                    'order_id' => $order->id,
                    'method' => $isCash && $order->payment_method === PaymentMethod::CashOnDelivery ? PaymentMethod::CashOnDelivery : $method,
                    'amount' => $collectedAmount,
                    'reference' => ($isCash ? 'Cobrado en efectivo por ' : 'Transferencia recibida por ').$courier->name,
                    'evidence_path' => is_string($evidence) ? $evidence : null,
                    'paid_at' => now(),
                    'recorded_by' => $courier->id,
                    'source' => 'courier',
                ])->save();
                $note .= ' · cobró $'.number_format((int) $collectedAmount, 0, ',', '.').' ('.$method->getLabel().')';
            }

            $locked->save();

            $this->logistics->to($locked->order, LogisticsStatus::Delivered, $courier, $note);

            return $locked;
        });
    }

    private function isValidProof(UploadedFile $file): bool
    {
        $mime = (string) $file->getMimeType();

        return ($file->getSize() ?: 0) <= self::MAX_PROOF_KILOBYTES * 1024
            && (str_starts_with($mime, 'image/') || $mime === 'application/pdf');
    }
}
