<?php

namespace App\Notifications;

use App\Domain\CatalogSync\SupplierPrices;
use App\Models\SupplierPriceLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo al proveedor con su enlace para registrar costos, precio sugerido y disponibilidad.
 */
class SupplierPriceRequest extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SupplierPriceLink $link) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $supplier = $this->link->supplier;
        $pending = app(SupplierPrices::class)->pendingCount($supplier, $this->link->offer_ids);

        return (new MailMessage)
            ->subject('IComez: registra los precios de tus productos')
            ->greeting("Hola {$supplier->name},")
            ->line('Para vender tus productos en IComez necesitamos tu costo y, si quieres, el precio sugerido al público y la disponibilidad.')
            ->when($pending > 0, fn (MailMessage $mail) => $mail->line("Tienes {$pending} productos sin precio."))
            ->line('Puedes escribirlos directamente en la página, como en una hoja de Excel, o descargar el Excel, llenarlo y subirlo. No necesitas cuenta.')
            ->action('Registrar mis precios', $this->link->publicUrl())
            ->line('El enlace vence el '.$this->link->expires_at->translatedFormat('j \d\e F').'.')
            ->salutation('Gracias, equipo IComez');
    }
}
