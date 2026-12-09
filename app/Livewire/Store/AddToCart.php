<?php

namespace App\Livewire\Store;

use App\Domain\Sales\BuyerProfile;
use App\Domain\Sales\Cart;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Selector de variante, cantidad y botones de compra en la ficha de producto.
 * El precio y la disponibilidad se recalculan en el servidor en cada acción.
 */
class AddToCart extends Component
{
    #[Locked]
    public int $productId;

    public ?int $variantId = null;

    public int $quantity = 1;

    public function mount(Product $product): void
    {
        $this->productId = $product->id;
        $variants = $this->variants();
        $this->variantId = ($variants->first(fn (ProductVariant $variant) => $variant->isSellable()) ?? $variants->first())?->id;
    }

    /** @return Collection<int, ProductVariant> */
    #[Computed]
    public function variants(): Collection
    {
        return ProductVariant::query()
            ->where('product_id', $this->productId)
            ->where('is_active', true)
            ->whereNotNull('price')
            ->whereHas('product', fn ($query) => $query->visibleInStore())
            ->with(['offers', 'product'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function selected(): ?ProductVariant
    {
        return $this->variants()->firstWhere('id', $this->variantId);
    }

    public function selectVariant(int $variantId): void
    {
        if ($this->variants()->contains('id', $variantId)) {
            $this->variantId = $variantId;
        }
    }

    public function increment(): void
    {
        $this->quantity = min(Cart::MAX_QUANTITY_PER_LINE, $this->quantity + 1);
    }

    public function decrement(): void
    {
        $this->quantity = max(1, $this->quantity - 1);
    }

    public function add(Cart $cart): void
    {
        if ($this->addSelected($cart)) {
            $this->dispatch('cart-updated', added: $this->selected()?->product->name);
        }
    }

    /** «Lo quiero»: suma al pedido y abre el pedido vivo listo para confirmar (ADR-013). */
    public function buyNow(Cart $cart): void
    {
        if ($this->addSelected($cart)) {
            $this->dispatch('cart-updated', open: true);
        }
    }

    /** Zona elegida en «Entregar en», para mostrar envío y tiempo de llegada. */
    #[Computed]
    public function deliveryZone(): ?ShippingZone
    {
        $zoneId = app(BuyerProfile::class)->zoneId();

        return $zoneId === null ? null : ShippingZone::query()->active()->find($zoneId);
    }

    #[On('delivery-updated')]
    public function refreshDelivery(): void
    {
        unset($this->deliveryZone);
    }

    public function render(): View
    {
        return view('livewire.store.add-to-cart');
    }

    private function addSelected(Cart $cart): bool
    {
        $variant = $this->selected();

        if ($variant === null || ! $variant->isSellable()) {
            $this->addError('variantId', 'Esta opción no está disponible en este momento.');

            return false;
        }

        $cart->add($variant->id, max(1, min(Cart::MAX_QUANTITY_PER_LINE, $this->quantity)));
        $this->quantity = 1;

        return true;
    }
}
