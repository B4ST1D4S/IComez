<?php

namespace App\Notifications;

use App\Domain\Orders\SupplierDispatches;
use App\Models\SupplierDispatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo automático al proveedor con su guía de despacho (D-36): los mismos campos de su
 * formulario y el botón a su mini módulo de guías. Va cifrado en la cola (datos del cliente).
 */
class SupplierDispatchMail extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public int $dispatchId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var SupplierDispatch $dispatch */
        $dispatch = SupplierDispatch::query()->withoutGlobalScopes()->with(['order', 'supplier'])->findOrFail($this->dispatchId);
        $dispatches = app(SupplierDispatches::class);
        $mail = (new MailMessage)
            ->subject("Nueva guía {$dispatch->code} de {$dispatch->company_name} · cobrar \$".number_format($dispatch->amount_to_collect, 0, ',', '.'))
            ->greeting("¡Hola, {$dispatch->supplier->name}!")
            ->line("Tienes una entrega nueva ({$dispatch->payment_method->getLabel()}). Estos son los datos:");

        foreach (explode("\n", $dispatch->order->exists ? $dispatches->message($dispatch) : '') as $line) {
            if (trim($line) !== '' && ! str_starts_with($line, 'Gestiona tus guías')) {
                $mail->line(str_replace('*', '**', $line));
            }
        }

        return $mail
            ->action('Ver y gestionar mis guías', $dispatches->link($dispatch->supplier))
            ->line('Desde ahí marca «Aceptar», «Despachada», «Entregada», «Novedad» o «Devuelta». IComez lo ve al instante.');
    }
}
