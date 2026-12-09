<?php

namespace App\Livewire\Store;

use App\Livewire\Store\Concerns\PlacesStoreOrder;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Checkout en una sola página (ADR-007). Es la versión completa de la barra de
 * «pedido vivo» (ADR-013): comparte con ella campos, validaciones y datos recordados.
 */
#[Layout('layouts::store')]
#[Title('Finalizar pedido')]
class Checkout extends Component
{
    use PlacesStoreOrder;

    public function placeOrder(): void
    {
        $order = $this->submitStoreOrder();

        if ($order === null) {
            return;
        }

        session()->flash('order_placed', $order->code);
        $this->redirectRoute('store.tracking', ['token' => $order->tracking_token]);
    }

    public function render(): View
    {
        return view('livewire.store.checkout')->layoutData(['title' => 'Finalizar pedido', 'noindex' => true]);
    }
}
