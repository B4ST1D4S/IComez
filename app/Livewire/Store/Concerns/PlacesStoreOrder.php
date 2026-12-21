<?php

namespace App\Livewire\Store\Concerns;

use App\Domain\Bonuses\CustomerBonuses;
use App\Domain\Deliveries\Coordinates;
use App\Domain\Orders\Actions\PlaceOrder;
use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sales\BuyerProfile;
use App\Domain\Sales\Cart;
use App\Domain\Sales\CartLine;
use App\Domain\Sellers\SellerReferrals;
use App\Enums\PaymentMethod;
use App\Models\CustomerBonus;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Models\User;
use App\Support\PaymentOptions;
use App\Support\StorePromo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Datos y reglas para crear un pedido desde la tienda. Lo comparten la barra de
 * «pedido vivo» y la página de checkout (ADR-007 y ADR-013): mismos campos,
 * mismas validaciones, mismo límite contra abuso y datos recordados.
 */
trait PlacesStoreOrder
{
    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public ?int $zoneId = null;

    public string $address = '';

    public string $neighborhood = '';

    public string $addressDetails = '';

    /**
     * Punto de entrega que el cliente compartió con su GPS (opcional, D-37).
     *
     * @var array{lat: string, lng: string, accuracy: ?int}|null
     */
    #[Locked]
    public ?array $deliveryLocation = null;

    public string $notes = '';

    public string $paymentMethod = 'bank_transfer';

    public bool $acceptsPolicy = false;

    /** Usar el mejor bono disponible del cliente en este pedido (D-55). */
    public bool $useBonus = true;

    /** Guardar los datos en este dispositivo para el próximo pedido. */
    public bool $rememberMe = true;

    /** Campo trampa: los humanos no lo ven; si llega lleno es un bot. */
    public string $website = '';

    /** Máximo de pedidos por IP en la ventana de tiempo (protección contra abuso). */
    protected int $maxOrderAttempts = 5;

    protected int $orderAttemptsDecaySeconds = 600;

    /** Precarga los datos de la cuenta o los recordados en el dispositivo. */
    public function mountPlacesStoreOrder(): void
    {
        $profile = app(BuyerProfile::class);
        $remembered = $profile->data();

        $this->name = (string) ($remembered['name'] ?? '');
        $this->phone = isset($remembered['phone']) ? substr((string) $remembered['phone'], 2) : '';
        $this->email = (string) ($remembered['email'] ?? '');
        $this->address = (string) ($remembered['address'] ?? '');
        $this->neighborhood = (string) ($remembered['neighborhood'] ?? '');
        $this->addressDetails = (string) ($remembered['addressDetails'] ?? '');
        $this->acceptsPolicy = ($remembered['consentVersion'] ?? null) === config('icomez.privacy_policy_version');

        // Solo los medios que el administrador dejó activos, incluidos los propios (Configuración comercial).
        $activeMethods = array_column(app(PaymentOptions::class)->choices(), 'value');

        if (in_array($remembered['paymentMethod'] ?? null, $activeMethods, true)) {
            $this->paymentMethod = (string) $remembered['paymentMethod'];
        } elseif (! in_array($this->paymentMethod, $activeMethods, true) && $activeMethods !== []) {
            $this->paymentMethod = $activeMethods[0];
        }

        $account = $this->customerAccount();

        if ($account !== null) {
            $this->name = $this->name !== '' ? $this->name : $account->name;
            $this->email = $this->email !== '' ? $this->email : $account->email;
            $this->phone = $this->phone !== '' ? $this->phone : ($account->phone !== null ? substr($account->phone, 2) : '');
        }

        $this->zoneId = $this->zones()->firstWhere('id', $profile->zoneId())->id
            ?? ($this->zones()->count() === 1 ? $this->zones()->first()?->id : null);
    }

    /** @return list<CartLine> */
    #[Computed]
    public function lines(): array
    {
        return app(Cart::class)->lines();
    }

    /** @return Collection<int, ShippingZone> */
    #[Computed]
    public function zones(): Collection
    {
        // Una sola consulta por visita, compartida con la franja y la ficha (StorePromo es por solicitud).
        return app(StorePromo::class)->zones();
    }

    #[Computed]
    public function zone(): ?ShippingZone
    {
        return $this->zones()->firstWhere('id', $this->zoneId);
    }

    #[Computed]
    public function subtotal(): int
    {
        return Cart::subtotal($this->lines());
    }

    #[Computed]
    public function shippingFee(): ?int
    {
        return $this->zone()?->feeFor($this->subtotal());
    }

    /** Mejor bono del cliente con sesión que aplica a esta compra (D-55). */
    #[Computed]
    public function bonus(): ?CustomerBonus
    {
        return app(CustomerBonuses::class)->bestFor($this->customerAccount()?->customer_id, $this->subtotal());
    }

    /** Bono que aún no aplica por compra mínima: para decir cuánto falta. */
    #[Computed]
    public function pendingBonus(): ?CustomerBonus
    {
        return $this->bonus() === null
            ? app(CustomerBonuses::class)->usableFor($this->customerAccount()?->customer_id)->sortBy('min_purchase')->first()
            : null;
    }

    #[Computed]
    public function bonusDiscount(): int
    {
        return $this->useBonus ? ($this->bonus()?->discountFor($this->subtotal()) ?? 0) : 0;
    }

    /** Hay datos completos guardados: se muestra el resumen en lugar del formulario. */
    #[Computed]
    public function hasSavedDetails(): bool
    {
        return $this->name !== '' && CheckoutData::normalizePhone($this->phone) !== null && $this->address !== '' && $this->zone() !== null;
    }

    public function updatedZoneId(): void
    {
        if ($this->zoneId !== null && $this->zones()->contains('id', $this->zoneId)) {
            app(BuyerProfile::class)->setZone($this->zoneId);
            $this->dispatch('delivery-updated');
        }

        if ($this->paymentMethod === PaymentMethod::CashOnDelivery->value && $this->zone()?->allows_cash_on_delivery === false) {
            $this->paymentMethod = PaymentMethod::BankTransfer->value;
        }
    }

    /** Guarda el punto que leyó el celular; rechaza lecturas inválidas o imprecisas. */
    public function setDeliveryLocation(mixed $point): void
    {
        $this->resetErrorBag('deliveryLocation');
        $coordinates = Coordinates::tryFrom(is_array($point) ? $point : null);

        if ($coordinates === null || ! $coordinates->isPrecise()) {
            $this->deliveryLocation = null;
            $this->addError('deliveryLocation', 'La ubicación no salió precisa. Activa el GPS e intenta de nuevo, o sigue solo con la dirección.');

            return;
        }

        $this->deliveryLocation = ['lat' => $coordinates->lat(), 'lng' => $coordinates->lng(), 'accuracy' => $coordinates->accuracy];
    }

    public function clearDeliveryLocation(): void
    {
        $this->deliveryLocation = null;
    }

    /**
     * Valida y crea el pedido con el contenido del carrito. Devuelve null si hubo
     * errores (quedan en la bolsa de errores del componente).
     */
    protected function submitStoreOrder(): ?Order
    {
        $key = 'checkout:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, $this->maxOrderAttempts)) {
            $this->addError('order', 'Hiciste varios pedidos seguidos. Espera unos minutos o escríbenos por WhatsApp.');

            return null;
        }

        $this->name = trim($this->name);
        $this->email = trim($this->email);

        $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (CheckoutData::normalizePhone((string) $value) === null) {
                    $fail('Escribe un celular colombiano válido de 10 dígitos (ej. 300 123 4567).');
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:160'],
            'zoneId' => ['required', 'integer', Rule::in($this->zones()->modelKeys())],
            'address' => ['required', 'string', 'min:5', 'max:200'],
            // Contra entrega: el mensajero (propio o del proveedor) necesita el barrio (D-36).
            'neighborhood' => [$this->paymentMethod === PaymentMethod::CashOnDelivery->value ? 'required' : 'nullable', 'string', 'max:100'],
            'addressDetails' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
            'paymentMethod' => ['required', Rule::in(array_column(app(PaymentOptions::class)->choices(), 'value'))],
            'acceptsPolicy' => ['accepted'],
            'rememberMe' => ['boolean'],
            'website' => ['max:0'],
        ], [
            'name.required' => 'Escribe tu nombre.',
            'name.min' => 'Escribe tu nombre completo.',
            'phone.required' => 'Escribe tu celular: por ahí te confirmamos el pedido.',
            'email.email' => 'Revisa el correo electrónico.',
            'zoneId.required' => 'Elige dónde te entregamos.',
            'zoneId.in' => 'Elige una zona de la lista.',
            'address.required' => 'Escribe la dirección de entrega.',
            'address.min' => 'La dirección parece incompleta.',
            'neighborhood.required' => 'Escribe tu barrio: lo necesita el mensajero para el contra entrega.',
            'paymentMethod.*' => 'Elige cómo quieres pagar.',
            'acceptsPolicy.accepted' => 'Necesitamos tu autorización para procesar el pedido.',
            'website.max' => 'No pudimos procesar el pedido.',
        ]);

        RateLimiter::hit($key, $this->orderAttemptsDecaySeconds);
        $cart = app(Cart::class);
        $payment = app(PaymentOptions::class)->resolve($this->paymentMethod) ?? ['method' => PaymentMethod::from($this->paymentMethod), 'name' => null];
        $phone = (string) CheckoutData::normalizePhone($this->phone);

        try {
            $order = app(PlaceOrder::class)->handle($cart->items(), new CheckoutData(
                name: $this->name,
                phone: $phone,
                email: $this->email !== '' ? mb_strtolower($this->email) : null,
                shippingZoneId: (int) $this->zoneId,
                address: trim($this->address),
                neighborhood: trim($this->neighborhood) ?: null,
                addressDetails: trim($this->addressDetails) ?: null,
                notes: trim($this->notes) ?: null,
                paymentMethod: $payment['method'],
                acceptsDataPolicy: $this->acceptsPolicy,
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
                userId: $this->customerAccount()?->id,
                sellerId: app(SellerReferrals::class)->sellerFor(request())?->id,
                location: Coordinates::tryFrom($this->deliveryLocation),
                bonusId: $this->bonusDiscount() > 0 ? $this->bonus()?->id : null,
                paymentMethodName: $payment['name'],
            ));
        } catch (OrderRuleException $exception) {
            $this->addError('order', $exception->getMessage());
            unset($this->lines, $this->bonus, $this->pendingBonus, $this->bonusDiscount);

            return null;
        }

        $profile = app(BuyerProfile::class);
        $profile->remember([
            'name' => $this->name,
            'phone' => $phone,
            'email' => $this->email !== '' ? mb_strtolower($this->email) : null,
            'zoneId' => (int) $this->zoneId,
            'address' => trim($this->address),
            'neighborhood' => trim($this->neighborhood) ?: null,
            'addressDetails' => trim($this->addressDetails) ?: null,
            'paymentMethod' => $this->paymentMethod,
            'consentVersion' => (string) config('icomez.privacy_policy_version'),
        ], $this->rememberMe);
        $profile->setOpenOrder($order->tracking_token);
        $profile->rememberOrder($order->tracking_token);
        $cart->clear();

        return $order;
    }

    /** Usuario con cuenta de cliente (no personal ni otros portales). */
    protected function customerAccount(): ?User
    {
        $user = auth()->user();

        return $user instanceof User && $user->portal() === 'customer' ? $user : null;
    }
}
