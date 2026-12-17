<?php

namespace App\Livewire\Store;

use App\Domain\Sales\BuyerProfile;
use App\Models\ShippingZone;
use App\Support\StorePromo;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * «Entregar en» (ADR-013): el cliente elige su zona una vez y la tienda le muestra
 * envío y tiempo de llegada en todas partes, sin sorpresas al final.
 */
class DeliveryPicker extends Component
{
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
        return $this->zones()->firstWhere('id', app(BuyerProfile::class)->zoneId());
    }

    public function choose(int $zoneId): void
    {
        if (! $this->zones()->contains('id', $zoneId)) {
            return;
        }

        app(BuyerProfile::class)->setZone($zoneId);
        unset($this->zone);
        $this->dispatch('delivery-updated');
    }

    #[On('delivery-updated')]
    public function refreshZone(): void
    {
        unset($this->zone);
    }

    public function render(): View
    {
        return view('livewire.store.delivery-picker');
    }
}
