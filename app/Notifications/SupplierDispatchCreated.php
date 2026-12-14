<?php

namespace App\Notifications;

use App\Filament\Resources\SupplierDispatches\SupplierDispatchResource;
use App\Models\SupplierDispatch;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Aviso en la campana del panel: se creó una guía para un proveedor que despacha él mismo
 * (D-36). Trae el WhatsApp listo para enviársela (sin API oficial, D-11).
 */
class SupplierDispatchCreated extends Notification
{
    public function __construct(public SupplierDispatch $dispatch, public ?string $whatsappLink, public bool $emailed) {}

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
        $actions = [];

        if ($this->whatsappLink !== null) {
            $actions[] = Action::make('whatsapp')->label('Enviar por WhatsApp')->button()->color('success')->markAsRead()
                ->url($this->whatsappLink, shouldOpenInNewTab: true);
        }

        $actions[] = Action::make('open')->label('Ver guías')->link()
            ->url(SupplierDispatchResource::getUrl(panel: 'admin'));

        return FilamentNotification::make()
            ->title("Guía {$dispatch->code} para {$dispatch->supplier->name}")
            ->body("Pedido {$dispatch->order->code} · cobrar $".number_format($dispatch->amount_to_collect, 0, ',', '.').' en '.$dispatch->city.'. '
                .($this->emailed ? 'Ya se le envió por correo.' : 'No tiene correo registrado: envíasela por WhatsApp.'))
            ->icon('heroicon-o-truck')
            ->iconColor('info')
            ->actions($actions)
            ->getDatabaseMessage();
    }
}
