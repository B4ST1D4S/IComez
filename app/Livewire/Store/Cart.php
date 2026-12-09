<?php

namespace App\Livewire\Store;

use App\Domain\Orders\Actions\AddItemsToOrder;
use App\Domain\Orders\Actions\ChangeDeliveryAddress;
use App\Domain\Orders\Actions\ChangePaymentMethod;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sales\BuyerProfile;
use App\Domain\Sales\Cart as CartStore;
use App\Domain\Sales\CartLine;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Livewire\Store\Concerns\PlacesStoreOrder;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Support\PaymentOptions;
use App\Support\Storefront;
use App\Support\WhatsApp;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * «Pedido vivo» (ADR-013): reemplaza al carrito tradicional. Una barra fija muestra
 * el pedido en curso con envío, total y tiempo de llegada; al abrirla se confirma
 * deslizando, sin ir a otra página. Si el cliente ya tiene un pedido pendiente de
 * confirmación, lo nuevo se suma a ese pedido sin pagar otro envío. También permite
 * terminar la compra por WhatsApp con la lista armada.
 */
class Cart extends Component
{
    use PlacesStoreOrder;

    /** El cliente pidió hacer un pedido aparte aunque tenga uno abierto. */
    public bool $separateOrder = false;

    /** Mostrar el formulario aunque haya datos guardados. */
    public bool $editingDetails = false;

    /** Pedido abierto: el cliente está corrigiendo la dirección de entrega. */
    public bool $editingOpenAddress = false;

    public string $openAddress = '';

    public string $openNeighborhood = '';

    public string $openAddressDetails = '';

    #[On('cart-updated')]
    public function refreshCart(): void
    {
        unset($this->lines);
    }

    #[On('delivery-updated')]
    public function refreshDelivery(): void
    {
        $zoneId = app(BuyerProfile::class)->zoneId();

        if ($zoneId !== null && $this->zones()->contains('id', $zoneId)) {
            $this->zoneId = $zoneId;
        }
    }

    /** Agregado desde la tarjeta: «+» suma a la barra; «Lo quiero» además abre el pedido. */
    #[On('cart-add')]
    public function addVariant(int $variantId, bool $buy = false): void
    {
        $variant = ProductVariant::query()
            ->whereKey($variantId)
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->visibleInStore())
            ->with(['offers', 'product'])
            ->first();

        if ($variant === null || ! $variant->isSellable()) {
            return;
        }

        app(CartStore::class)->add($variant->id);
        unset($this->lines);
        $this->dispatch('cart-updated', open: $buy, added: $variant->product->name);
    }

    public function increment(int $variantId, CartStore $cart): void
    {
        $cart->update($variantId, ($cart->items()[$variantId] ?? 0) + 1);
        unset($this->lines);
    }

    public function decrement(int $variantId, CartStore $cart): void
    {
        $cart->update($variantId, ($cart->items()[$variantId] ?? 1) - 1);
        unset($this->lines);
    }

    public function remove(int $variantId, CartStore $cart): void
    {
        $cart->remove($variantId);
        unset($this->lines);
    }

    /** Pedido nuevo: el cliente elige cómo pagará. */
    public function choosePayment(string $method): void
    {
        $chosen = PaymentMethod::tryFrom($method);

        if ($chosen !== null && app(PaymentOptions::class)->isActive($chosen)) {
            $this->paymentMethod = $method;
            $this->resetErrorBag('paymentMethod');
        }
    }

    /** Pedido abierto: cambia cómo pagará (mientras siga en confirmación). */
    public function changeOpenPayment(string $method, ChangePaymentMethod $change): void
    {
        $order = $this->openOrder();
        $chosen = PaymentMethod::tryFrom($method);

        if ($order === null || $chosen === null) {
            return;
        }

        try {
            $change->byCustomer($order, $chosen);
        } catch (OrderRuleException $exception) {
            $this->addError('order', $exception->getMessage());
        }

        unset($this->openOrder);
    }

    public function editDetails(): void
    {
        $this->editingDetails = true;
    }

    /** Pedido abierto: abre el formulario con la dirección actual. */
    public function editOpenAddress(): void
    {
        $order = $this->openOrder();

        if ($order === null) {
            return;
        }

        $this->openAddress = $order->address;
        $this->openNeighborhood = (string) $order->neighborhood;
        $this->openAddressDetails = (string) $order->address_details;
        $this->editingOpenAddress = true;
    }

    public function cancelOpenAddress(): void
    {
        $this->editingOpenAddress = false;
        $this->resetErrorBag(['openAddress', 'openNeighborhood', 'openAddressDetails']);
    }

    /** Pedido abierto: guarda la nueva dirección (mientras siga en confirmación). */
    public function saveOpenAddress(ChangeDeliveryAddress $change): void
    {
        $this->validate([
            'openAddress' => ['required', 'string', 'min:5', 'max:200'],
            'openNeighborhood' => ['nullable', 'string', 'max:100'],
            'openAddressDetails' => ['nullable', 'string', 'max:150'],
        ], [
            'openAddress.required' => 'Escribe la dirección de entrega.',
            'openAddress.min' => 'La dirección parece incompleta.',
        ]);

        $order = $this->openOrder();

        if ($order === null) {
            $this->addError('order', 'Tu pedido ya fue confirmado. Escríbenos por WhatsApp para cambiar la dirección.');

            return;
        }

        try {
            $change->byCustomer($order, $this->openAddress, $this->openNeighborhood, $this->openAddressDetails);
        } catch (OrderRuleException $exception) {
            $this->addError('openAddress', $exception->getMessage());

            return;
        }

        // El próximo pedido también usará la dirección nueva.
        $this->address = trim($this->openAddress);
        $this->neighborhood = trim($this->openNeighborhood);
        $this->addressDetails = trim($this->openAddressDetails);
        $this->editingOpenAddress = false;
        unset($this->openOrder);
        $this->dispatch('open-address-saved');
    }

    /** Pedido pendiente del cliente al que todavía se le pueden sumar productos. */
    #[Computed]
    public function openOrder(): ?Order
    {
        $token = app(BuyerProfile::class)->openOrderToken();

        if ($token === null) {
            return null;
        }

        $order = Order::query()->where('tracking_token', $token)->first();

        if ($order === null || ! $order->acceptsCustomerAdditions()) {
            app(BuyerProfile::class)->clearOpenOrder();

            return null;
        }

        return $order;
    }

    /**
     * Pedidos del cliente que aún no se entregan (ni se cancelan), para avisarle desde el rayo
     * y llevarlo al seguimiento como en una app: los de su cuenta (en cualquier celular o PC) y
     * los hechos o abiertos en este dispositivo aun sin cuenta. No se buscan por celular: nadie ve
     * pedidos ajenos registrándose con un número que no es suyo.
     *
     * @return Collection<int, Order>
     */
    #[Computed]
    public function activeOrders(): Collection
    {
        $user = auth()->user();
        $tokens = app(BuyerProfile::class)->recentOrderTokens();
        $openToken = app(BuyerProfile::class)->openOrderToken();

        if ($openToken !== null) {
            $tokens[] = $openToken;
        }

        if ($user === null && $tokens === []) {
            return new Collection;
        }

        return Order::query()
            ->with('delivery')
            ->where(function ($query) use ($user, $tokens): void {
                $query->whereIn('tracking_token', $tokens);

                if ($user !== null) {
                    $query->orWhere('user_id', $user->id);
                }
            })
            ->whereNotIn('status', [OrderStatus::Completed, OrderStatus::Cancelled, OrderStatus::Draft])
            ->latest('placed_at')
            ->limit(5)
            ->get()
            ->filter(fn (Order $order) => $order->trackingStep() < 4)
            ->values();
    }

    /** Se suma al pedido abierto (si no pidió uno aparte). */
    #[Computed]
    public function addsToOpenOrder(): bool
    {
        return ! $this->separateOrder && $this->openOrder() !== null;
    }

    /** Enlace para terminar la compra por WhatsApp con la lista armada (sin crear el pedido). */
    #[Computed]
    public function whatsappLink(): ?string
    {
        return WhatsApp::link(
            app(Storefront::class)->whatsappNumber(),
            WhatsApp::cartMessage($this->lines(), $this->zone(), $this->openOrder()?->code),
        );
    }

    /** Desliza para pedir: crea el pedido sin salir de la página. */
    public function placeOrder(): void
    {
        $order = $this->submitStoreOrder();

        if ($order === null) {
            return;
        }

        session()->flash('order_placed', $order->code);
        $this->redirectRoute('store.tracking', ['token' => $order->tracking_token]);
    }

    /** Desliza para sumar: agrega lo del carrito al pedido abierto. */
    public function addToOpenOrder(AddItemsToOrder $addItems, CartStore $cart): void
    {
        $order = $this->openOrder();

        if ($order === null) {
            $this->addError('order', 'Tu pedido anterior ya fue confirmado. Completa los datos para hacer uno nuevo.');
            unset($this->openOrder);

            return;
        }

        try {
            $order = $addItems->handle($order, $cart->items());
        } catch (OrderRuleException $exception) {
            $this->addError('order', $exception->getMessage());
            unset($this->lines, $this->openOrder);

            return;
        }

        $cart->clear();
        session()->flash('order_updated', $order->code);
        $this->redirectRoute('store.tracking', ['token' => $order->tracking_token]);
    }

    public function render(): View
    {
        $lines = $this->lines();

        return view('livewire.store.cart', [
            'lines' => $lines,
            'count' => array_sum(array_map(fn (CartLine $line) => $line->quantity, $lines)),
            'subtotal' => CartStore::subtotal($lines),
        ]);
    }
}
