<?php

use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Livewire\Store\TrackingStatus;
use App\Models\ShippingZone;
use App\Support\WhatsApp;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('la línea de pasos del seguimiento se refresca sola con lo que cambia el panel', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);

    $status = Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])
        ->assertSeeHtml('wire:poll.15s.visible')->assertSeeHtml('x-on:visibilitychange.document')
        ->assertSee('Se actualiza solo')
        ->assertViewHas('step', 0);

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);
    $status->call('$refresh')->assertViewHas('step', 1);

    app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Preparing, $user);
    app(ChangeLogisticsStatus::class)->handle(withGuide($order->fresh()), LogisticsStatus::Dispatched, $user);
    $status->call('$refresh')->assertViewHas('step', 3)->assertSee('va en camino');
});

it('el token del seguimiento no se puede cambiar desde el navegador', function () {
    storefrontOrganization();
    $order = placeOrder([sellableVariant()->id => 1]);

    Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])->set('token', 'otro');
})->throws(CannotUpdateLockedPropertyException::class);

it('arma el aviso de WhatsApp según el estado del pedido', function () {
    $user = actingAsRole('admin');
    $zone = ShippingZone::factory()->create(['name' => 'Jamundí', 'fee' => 5_000, 'delivery_estimate' => '24 horas']);
    $order = placeOrder([sellableVariant(price: 40_000)->id => 1], $zone, PaymentMethod::CashOnDelivery);

    expect(WhatsApp::statusUpdateMessage($order))->toContain('Recibimos tu pedido *'.$order->code.'*')
        ->toContain($order->trackingUrl());

    $order = app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);
    expect(WhatsApp::statusUpdateMessage($order))->toContain('Confirmamos la disponibilidad')->toContain('Pagas $45.000 al recibirlo');

    app(ChangeLogisticsStatus::class)->handle($order, LogisticsStatus::Preparing, $user);
    app(ChangeLogisticsStatus::class)->handle(withGuide($order->fresh()), LogisticsStatus::Dispatched, $user);
    $order = app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::OutForDelivery, $user);
    expect(WhatsApp::statusUpdateMessage($order))->toContain('va en camino a Jamundí (llega en 24 horas)')->toContain('Recuerda tener $45.000')->toContain('Guía Servientrega')
        ->and(WhatsApp::statusUpdateLink($order))->toStartWith('https://wa.me/'.$order->customer_phone.'?text=');
});

it('después de cambiar el estado en el panel ofrece avisar al cliente por WhatsApp', function () {
    actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('confirm');

    app(NotificationMailbox::class)->flush();
    $panel = new Notifications;
    $panel->mount();
    $panel->pullNotifications();
    $notification = $panel->notifications->first(fn (Notification $item) => $item->getTitle() === 'Pedido confirmado');
    $url = $notification?->getActions()[0]->getUrl();

    expect($url)->toStartWith('https://wa.me/'.$order->customer_phone)
        ->and(urldecode((string) $url))->toContain('Confirmamos la disponibilidad de tu pedido *'.$order->code.'*');
});
