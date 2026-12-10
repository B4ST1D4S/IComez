<?php

use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\RegisterPayment;
use App\Domain\Orders\Actions\ReviewPayment;
use App\Domain\Orders\OrderProgress;
use App\Domain\Orders\SupplierConfirmations;
use App\Enums\LogisticsStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\SupplierConfirmation;
use App\Support\MediaStorage;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake(MediaStorage::PRIVATE_DISK));

/** @return array<string, string> */
function stepStates(array $progress): array
{
    return collect($progress['steps'])->pluck('state', 'key')->all();
}

it('muestra que el pedido espera al proveedor y qué hacer', function () {
    actingAsRole('admin');
    $variant = sellableVariant();
    $variant->preferredOffer->supplier->update(['name' => 'ViralTech']);
    $order = placeOrder([$variant->id => 1]);

    $progress = OrderProgress::for($order->fresh());

    expect($progress['headline'])->toBe('Esperando al proveedor')
        ->and($progress['tone'])->toBe('warning')
        ->and($progress['next'])->toContain('Preguntar a')
        ->and(stepStates($progress))->toMatchArray(['received' => 'done', 'confirmed' => 'current', 'paid' => 'todo', 'completed' => 'todo'])
        ->and($progress['steps'][1]['detail'])->toBe('Esperando a ViralTech');
});

it('marca en rojo cuando el proveedor no tiene existencia', function () {
    actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);
    $confirmation = SupplierConfirmation::query()->sole();
    app(SupplierConfirmations::class)->respond($confirmation, [$confirmation->items[0]['order_item_id'] => false], 'link');

    $progress = OrderProgress::for($order->fresh());

    expect($progress['tone'])->toBe('danger')
        ->and(stepStates($progress)['confirmed'])->toBe('blocked');
});

it('avanza con el despacho y el pago hasta completarse', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true]);
    $order = placeOrder([sellableVariant(ownStock: 3)->id => 1]);

    expect(OrderProgress::for($order->fresh())['headline'])->toBe('Listo para preparar');

    app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Preparing, $user);
    app(ChangeLogisticsStatus::class)->handle(withGuide($order->fresh()), LogisticsStatus::Dispatched, $user);
    $progress = OrderProgress::for($order->fresh());

    expect($progress['headline'])->toBe('En camino al cliente')
        ->and(stepStates($progress))->toMatchArray(['confirmed' => 'done', 'preparing' => 'done', 'dispatched' => 'done', 'delivered' => 'current'])
        ->and($progress['steps'][4]['detail'])->toContain('·');

    app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Delivered, $user);
    $payment = app(RegisterPayment::class)->handle($order->fresh(), PaymentMethod::BankTransfer, $order->total, $user, 'TRX-9');
    app(ReviewPayment::class)->handle($payment, true, $user);
    $progress = OrderProgress::for($order->fresh());

    expect($progress['headline'])->toBe('Pedido completado')
        ->and($progress['percent'])->toBe(100);
});

it('el contra entrega no bloquea: se cobra al entregar', function () {
    actingAsRole('admin');
    $order = placeOrder([sellableVariant(ownStock: 2)->id => 1], method: PaymentMethod::CashOnDelivery);

    $progress = OrderProgress::for($order->fresh());

    expect(stepStates($progress)['paid'])->toBe('waiting')
        ->and(stepStates($progress)['preparing'])->toBe('current');
});

it('muestra el progreso en la lista y en el pedido', function () {
    actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);

    Livewire::test(ListOrders::class)->assertOk()->assertSee('Esperando al proveedor');
    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertOk()
        ->assertSee('Esperando al proveedor')->assertSee('Siguiente:');
});

it('la ficha y la lista de pedidos se actualizan solas mientras el pedido está abierto', function () {
    actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->assertSeeHtml('wire:poll.10s')->assertSeeHtml('x-on:visibilitychange.document');
    Livewire::test(ListOrders::class)->assertSeeHtml('wire:poll.15s');
});
