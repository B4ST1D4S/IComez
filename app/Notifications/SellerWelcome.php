<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo al vendedor aprobado con su usuario y contraseña. Va cifrado en la cola: la
 * contraseña no queda legible en la tabla de trabajos.
 */
class SellerWelcome extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $password) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('IComez: ya eres vendedor, estos son tus datos de ingreso')
            ->greeting('¡Hola '.str((string) $notifiable->name)->before(' ').'!')
            ->line('Aprobamos tu solicitud: ya haces parte de la red de vendedores de IComez.')
            ->line('**Usuario:** '.$notifiable->email)
            ->line('**Contraseña:** '.$this->password)
            ->line('Al ingresar por primera vez completa tus datos (documento, celulares y dirección) y te mostramos tu enlace para empezar a vender.')
            ->action('Ingresar', route('store.login'))
            ->line('Te recomendamos cambiar la contraseña desde «¿Olvidaste tu contraseña?» si quieres una propia.');
    }
}
