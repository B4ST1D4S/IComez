<?php

namespace App\Domain\Sellers;

use App\Models\User;
use App\Notifications\SellerWelcome;
use App\Support\WhatsApp;

/**
 * Entrega del usuario y la contraseña a un vendedor recién aprobado: por correo (se envía
 * solo) y/o por WhatsApp (enlace con el mensaje listo para que el administrador lo envíe).
 */
class SellerCredentials
{
    public const EMAIL = 'email';

    public const WHATSAPP = 'whatsapp';

    /** @var array<string, string> */
    public const CHANNELS = [self::WHATSAPP => 'WhatsApp', self::EMAIL => 'Correo'];

    /**
     * @param  list<string>  $channels
     * @return ?string Enlace de WhatsApp con el mensaje, si se eligió WhatsApp.
     */
    public function deliver(User $seller, string $password, array $channels): ?string
    {
        if (in_array(self::EMAIL, $channels, true)) {
            $seller->notify(new SellerWelcome($password));
        }

        return in_array(self::WHATSAPP, $channels, true) ? WhatsApp::link($seller->phone, $this->message($seller, $password)) : null;
    }

    public function message(User $seller, string $password): string
    {
        return implode("\n", [
            '¡Hola '.str($seller->name)->before(' ').'! 🎉 Aprobamos tu solicitud: ya eres vendedor de IComez.',
            '',
            'Ingresa en: '.route('store.login'),
            'Usuario: '.$seller->email,
            'Contraseña: '.$password,
            '',
            'Al entrar por primera vez completa tus datos y te mostramos tu enlace para empezar a vender.',
        ]);
    }
}
