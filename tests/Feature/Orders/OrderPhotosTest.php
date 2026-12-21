<?php

use App\Filament\Resources\Orders\Pages\ListOrders;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

it('el pedido muestra la foto de cada producto (mini y grande) en el panel y en el seguimiento', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true]);
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();
    $variant = sellableVariant();
    Queue::fake();
    $variant->product->images()->create(['path' => 'productos/foto.jpg', 'sort_order' => 0])
        ->forceFill(['thumb_path' => 'productos/v/foto-600.webp', 'large_path' => 'productos/v/foto-1400.webp'])->saveQuietly();
    $order = placeOrder([$variant->id => 1]);

    $this->get("/admin/pedidos/{$order->id}")->assertOk()
        ->assertSee('data-order-item', false)
        ->assertSee('foto-600.webp', false)
        ->assertSee('foto-1400.webp', false);

    Livewire::test(ListOrders::class)->assertSee('foto-600.webp', false);

    $this->get(route('store.tracking', $order->tracking_token))->assertOk()
        ->assertSee('data-product-thumb', false)
        ->assertSee('foto-1400.webp', false);
});
