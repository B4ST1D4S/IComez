<?php

namespace App\Notifications;

use App\Filament\Resources\SupplierDispatches\SupplierDispatchResource;
use App\Models\SupplierDispatch;
use App\Support\WhatsApp;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Aviso en la campana: el proveedor reportó una novedad, devolución, falta de existencia o
 * dejó una nota en la guía (D-39). Trae el WhatsApp del cliente para resolver rápido.
 */
class SupplierDispatchUpdated extends Notification
{
    public function __construct(public SupplierDispatch $dispatch, public string $message) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $dispatch = $this->dispatch;

        return FilamentNotification::make()
            ->title("Guía {$dispatch->code} · {$dispatch->supplier->name}")
            ->body("Pedido {$dispatch->order->code} ({$dispatch->customer_name}). {$this->message}")
            ->icon($dispatch->status->getIcon())
            ->iconColor($dispatch->status->getColor())
            ->actions([
                Action::make('customer')->label('WhatsApp del cliente')->button()->color('success')
                    ->url(WhatsApp::link($dispatch->customer_phone, "Hola {$dispatch->customer_name}, te escribimos de IComez por tu pedido {$dispatch->order->code}."), shouldOpenInNewTab: true),
                Action::make('open')->label('Ver guías')->link()
                    ->url(SupplierDispatchResource::getUrl(panel: 'admin')),
            ])
            ->getDatabaseMessage();
    }
}
