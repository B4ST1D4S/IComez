<?php

namespace App\Notifications;

use App\Domain\Access\AccountCredentials;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo con el usuario y la contraseña de una cuenta creada o reiniciada en «Usuarios».
 * Va cifrado en la cola: la contraseña no queda legible en la tabla de trabajos.
 */
class AccountCredentialsMail extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $password, public bool $isReset = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $notifiable instanceof User ? AccountCredentials::loginUrl($notifiable) : route('store.login');

        return (new MailMessage)
            ->subject($this->isReset ? 'IComez: tu nueva contraseña' : 'IComez: tus datos de ingreso')
            ->greeting('¡Hola '.str((string) $notifiable->name)->before(' ').'!')
            ->line($this->isReset ? 'Te generamos una contraseña nueva para ingresar a IComez.' : 'Creamos tu cuenta en IComez. Estos son tus datos de ingreso:')
            ->line('**Usuario:** '.$notifiable->email)
            ->line('**Contraseña:** '.$this->password)
            ->action('Ingresar', $url)
            ->line('Guarda estos datos y no los compartas.');
    }
}
