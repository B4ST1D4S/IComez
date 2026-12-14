<?php

namespace App\Livewire\Store;

use App\Domain\Deliveries\Actions\ShareDeliveryDestination;
use App\Domain\Deliveries\Coordinates;
use App\Domain\Orders\Actions\SubmitPaymentProof;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Models\Order;
use App\Support\WhatsApp;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Línea de pasos del pedido en la página de seguimiento. Se refresca sola mientras el
 * cliente tiene la página abierta (cada 10 s si el mensajero va en camino, si no cada
 * 15 s, y al volver a la pestaña) y muestra el porcentaje del recorrido (ADR-014). Nunca muestra la ubicación
 * exacta del mensajero ni datos internos.
 */
class TrackingStatus extends Component
{
    use WithFileUploads;

    /** Comprobante de pago que sube el cliente (ADR-018). */
    public ?TemporaryUploadedFile $proof = null;

    public string $proofReference = '';

    public bool $proofSent = false;

    /** Enlace secreto del pedido: es la única credencial (ADR-007). */
    #[Locked]
    public string $token;

    public bool $locationShared = false;

    /**
     * El cliente comparte su ubicación para que el mensajero llegue directo.
     *
     * @param  array<string, mixed>  $point
     */
    public function shareLocation(array $point): void
    {
        $key = 'share-location:'.$this->token;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('location', 'Ya recibimos tu ubicación. Intenta de nuevo en unos minutos.');

            return;
        }

        RateLimiter::hit($key, 600);
        $coordinates = Coordinates::tryFrom($point);

        try {
            if ($coordinates === null) {
                throw new OrderRuleException('No pudimos leer tu ubicación.');
            }

            app(ShareDeliveryDestination::class)->handle($this->order(), $coordinates);
            $this->locationShared = true;
        } catch (OrderRuleException $exception) {
            $this->addError('location', $exception->getMessage());
        }
    }

    /** El cliente sube su comprobante de transferencia o Nequi (queda «Por verificar»). */
    public function submitProof(): void
    {
        $key = 'payment-proof:'.$this->token;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('proof', 'Ya recibimos varios comprobantes. Intenta de nuevo más tarde.');

            return;
        }

        $this->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:'.SubmitPaymentProof::MAX_KILOBYTES],
            'proofReference' => ['nullable', 'string', 'max:80'],
        ], [
            'proof.required' => 'Elige la foto o el PDF del comprobante.',
            'proof.mimes' => 'El comprobante debe ser una foto o un PDF.',
            'proof.max' => 'El comprobante pesa más de 5 MB.',
        ]);

        RateLimiter::hit($key, 3600);

        try {
            app(SubmitPaymentProof::class)->handle($this->order(), $this->proof, $this->proofReference);
            $this->reset('proof', 'proofReference');
            $this->proofSent = true;
        } catch (OrderRuleException $exception) {
            $this->addError('proof', $exception->getMessage());
        }
    }

    public function render(): View
    {
        $order = $this->order()->load('delivery.courier');
        $delivery = $order->delivery;

        return view('livewire.store.tracking-status', [
            'order' => $order,
            'delivery' => $delivery,
            'step' => $order->trackingStep(),
            'steps' => Order::TRACKING_STEPS,
            'processProgress' => $order->trackingProgress(),
            'routeProgress' => $delivery?->currentProgress(),
            'onRoute' => in_array($delivery?->status, [DeliveryStatus::OnRoute, DeliveryStatus::Issue], true),
            // Pago por transferencia una vez confirmado (nunca antes: ADR-007).
            'canPay' => in_array($order->status, [OrderStatus::Confirmed, OrderStatus::InProgress], true)
                && $order->payment_method === PaymentMethod::BankTransfer && $order->balanceDue() > 0,
            'proofInReview' => $order->payments()->where('source', 'customer')->where('status', PaymentRecordStatus::PendingReview->value)->exists(),
            'paymentDetails' => WhatsApp::paymentDetails($order),
            'shipment' => $order->shipments()->where('kind', 'outbound')->first(),
            'parcels' => $parcels = $order->supplierDispatches()->whereNot('status', 'cancelled')->get(['id', 'status', 'items']),
            'parcelsArePartial' => $parcels->sum(fn ($parcel) => count($parcel->items)) < $order->items()->count(),
        ]);
    }

    private function order(): Order
    {
        return Order::query()->where('tracking_token', $this->token)->firstOrFail();
    }
}
