<?php

namespace App\Livewire\Store;

use App\Domain\Deliveries\Actions\CompleteDelivery;
use App\Domain\Deliveries\Actions\RecordCourierPosition;
use App\Domain\Deliveries\Actions\ReportDeliveryIssue;
use App\Domain\Deliveries\Actions\StartDelivery;
use App\Domain\Deliveries\Coordinates;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Portal del mensajero (ADR-014): sus entregas asignadas, salir a entregar compartiendo
 * (si lo autoriza) su ubicación, reportar novedades y entregar con foto y firma.
 * Solo ve lo necesario para entregar: nunca costos ni precios de compra.
 */
#[Layout('layouts::courier')]
#[Title('Mis entregas')]
class CourierDeliveries extends Component
{
    use WithFileUploads;

    /** Entrega cuyo formulario de prueba está abierto. */
    public ?int $completingId = null;

    public string $recipientName = '';

    /**
     * Cómo se resuelve el pago pendiente al entregar (ADR-018): «cash» (efectivo),
     * «bank_transfer» (transferencia o Nequi, con foto del comprobante) o «unpaid»
     * (la tienda autorizó entregar sin pago). Vacío si el pedido ya está pagado.
     */
    public string $paymentChoice = '';

    /** Valor que cobró el mensajero. */
    public string $collectedAmount = '';

    /** @var TemporaryUploadedFile|null Foto o PDF del comprobante de transferencia. */
    public $paymentProof = null;

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public ?int $reportingId = null;

    public string $issueNote = '';

    /** @return Collection<int, Delivery> */
    #[Computed]
    public function active(): Collection
    {
        return $this->deliveries()
            ->where('status', '!=', DeliveryStatus::Delivered->value)
            ->orderByRaw("case status when 'on_route' then 0 when 'issue' then 1 else 2 end")
            ->oldest()
            ->get();
    }

    /** @return Collection<int, Delivery> */
    #[Computed]
    public function deliveredToday(): Collection
    {
        return $this->deliveries()
            ->where('status', DeliveryStatus::Delivered->value)
            ->where('delivered_at', '>=', now('America/Bogota')->startOfDay())
            ->latest('delivered_at')
            ->get();
    }

    /** @param  array<string, mixed>|null  $origin */
    public function start(int $deliveryId, int $minutes, bool $sharesLocation, ?array $origin = null): void
    {
        $this->attempt(fn () => app(StartDelivery::class)->handle($this->find($deliveryId), $this->courier(), $minutes, $sharesLocation, Coordinates::tryFrom($origin)));
    }

    /**
     * Posición enviada por el celular durante la ruta. Devuelve el progreso para la barra.
     *
     * @param  array<string, mixed>  $point
     */
    public function ping(int $deliveryId, array $point): int
    {
        $this->skipRender();
        $coordinates = Coordinates::tryFrom($point);

        return $coordinates === null ? 0 : app(RecordCourierPosition::class)->handle($this->find($deliveryId), $this->courier(), $coordinates);
    }

    public function openProof(int $deliveryId): void
    {
        $this->resetErrorBag();
        $this->completingId = $deliveryId;
        $this->reportingId = null;
        $order = $this->find($deliveryId)->order;
        $this->recipientName = $order->customer_name;
        $this->paymentChoice = $order->payment_method === PaymentMethod::CashOnDelivery ? 'cash' : '';
        $this->collectedAmount = (string) $order->balanceToCollect();
        $this->paymentProof = null;
        $this->photo = null;
    }

    /** @param  array<string, mixed>|null  $point */
    public function complete(string $signature, ?array $point = null): void
    {
        if ($this->completingId === null) {
            return;
        }

        $this->validate([
            'recipientName' => ['required', 'string', 'min:3', 'max:120'],
            'photo' => ['required', 'image', 'max:8192'],
        ], [
            'recipientName.*' => 'Escribe el nombre de quien recibe.',
            'photo.required' => 'Toma la foto de la entrega.',
            'photo.image' => 'La foto debe ser una imagen.',
            'photo.max' => 'La foto pesa más de 8 MB.',
        ]);

        $png = str_starts_with($signature, 'data:image/png;base64,') ? base64_decode(substr($signature, 22), true) : false;
        $delivery = $this->find($this->completingId);

        // Si el equipo ya registró el pago mientras tanto, no se cobra nada.
        $pending = $delivery->order->balanceToCollect() > 0;
        $method = $pending ? PaymentMethod::tryFrom($this->paymentChoice) : null;
        $digits = (string) preg_replace('/\D+/', '', $this->collectedAmount);

        if ($pending && $this->paymentChoice === '') {
            $this->addError('delivery', 'Elige cómo pagó el cliente antes de confirmar la entrega.');

            return;
        }

        if ($method === PaymentMethod::BankTransfer) {
            $this->validate(['paymentProof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:8192']], [
                'paymentProof.required' => 'Toma la foto del comprobante.',
                'paymentProof.*' => 'El comprobante debe ser una foto o un PDF de máximo 8 MB.',
            ]);
        }

        $done = $this->attempt(fn () => app(CompleteDelivery::class)->handle(
            $delivery, $this->courier(), $this->recipientName, $this->photo, $png === false ? '' : $png, Coordinates::tryFrom($point),
            collectedAmount: $method !== null && $digits !== '' ? (int) $digits : null,
            collectedMethod: $method,
            paymentProof: $method === PaymentMethod::BankTransfer ? $this->paymentProof : null,
            deliverWithoutPayment: $pending && $this->paymentChoice === 'unpaid',
        ));

        if ($done) {
            $this->reset('completingId', 'recipientName', 'photo', 'paymentChoice', 'collectedAmount', 'paymentProof');
            session()->flash('courier_done', 'Pedido '.$delivery->order->code.' entregado. ¡Buen trabajo!');
        }
    }

    public function openIssue(int $deliveryId): void
    {
        $this->resetErrorBag();
        $this->reportingId = $deliveryId;
        $this->completingId = null;
        $this->issueNote = '';
    }

    public function reportIssue(): void
    {
        if ($this->reportingId === null) {
            return;
        }

        if ($this->attempt(fn () => app(ReportDeliveryIssue::class)->handle($this->find((int) $this->reportingId), $this->courier(), $this->issueNote))) {
            $this->reset('reportingId', 'issueNote');
        }
    }

    public function cancelForms(): void
    {
        $this->reset('completingId', 'reportingId', 'recipientName', 'photo', 'issueNote', 'paymentChoice', 'collectedAmount', 'paymentProof');
        $this->resetErrorBag();
    }

    public function render(): View
    {
        return view('livewire.store.courier-deliveries', [
            'courier' => $this->courier(),
            'routeMinutes' => StartDelivery::ROUTE_MINUTES,
            'pingSeconds' => (int) config('icomez.delivery_ping_seconds', 20),
        ]);
    }

    /** Ejecuta una acción de dominio y muestra su mensaje de error si falla. */
    private function attempt(\Closure $callback): bool
    {
        try {
            $callback();
        } catch (OrderRuleException $exception) {
            $this->addError('delivery', $exception->getMessage());

            return false;
        }

        unset($this->active, $this->deliveredToday);

        return true;
    }

    /** Solo las entregas asignadas a quien inició sesión. */
    private function find(int $deliveryId): Delivery
    {
        return $this->deliveries()->findOrFail($deliveryId);
    }

    /** @return Builder<Delivery> */
    private function deliveries(): Builder
    {
        return Delivery::query()->where('courier_id', $this->courier()->id)->with(['order.items.supplierOffer.supplier', 'order.items.product.images', 'order.items.product.defaultVariant.offers.catalogSourceItem', 'order.payments']);
    }

    private function courier(): User
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->hasPortal('courier')) {
            abort(403);
        }

        return $user;
    }
}
