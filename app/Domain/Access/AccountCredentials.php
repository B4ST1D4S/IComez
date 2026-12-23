<?php

namespace App\Domain\Access;

use App\Models\User;
use App\Notifications\AccountCredentialsMail;
use App\Support\Permissions;
use App\Support\WhatsApp;

/**
 * Entrega del usuario y la contraseña de una cuenta creada o reiniciada en «Usuarios»:
 * por correo (se envía solo, cifrado en la cola) y/o por WhatsApp (enlace con el mensaje
 * listo para que el administrador lo envíe). Más adelante se automatizará el WhatsApp.
 */
class AccountCredentials
{
    public const EMAIL = 'email';

    public const WHATSAPP = 'whatsapp';

    /** @var array<string, string> */
    public const CHANNELS = [self::WHATSAPP => 'WhatsApp', self::EMAIL => 'Correo'];

    /**
     * @param  list<string>  $channels
     * @return array{whatsapp: ?string, emailed: bool}
     */
    public function deliver(User $user, string $password, array $channels, bool $isReset = false): array
    {
        $emailed = in_array(self::EMAIL, $channels, true) && filled($user->email);

        if ($emailed) {
            $user->notify(new AccountCredentialsMail($password, $isReset));
        }

        $whatsapp = in_array(self::WHATSAPP, $channels, true)
            ? (WhatsApp::link($user->phone, $this->message($user, $password, $isReset)) ?? WhatsApp::share($this->message($user, $password, $isReset)))
            : null;

        return ['whatsapp' => $whatsapp, 'emailed' => $emailed];
    }

    public function message(User $user, string $password, bool $isReset = false): string
    {
        return implode("\n", [
            '¡Hola '.str($user->name)->before(' ').'! Te escribe IComez.',
            $isReset ? 'Te generamos una contraseña nueva.' : 'Creamos tu cuenta como '.self::rolesText($user).'.',
            '',
            'Ingresa en: '.self::loginUrl($user),
            'Usuario: '.$user->email,
            'Contraseña: '.$password,
            '',
            'Guarda estos datos y no los compartas.',
        ]);
    }

    /** Sus roles en texto: «Vendedor y Mensajero» (D-63). */
    public static function rolesText(User $user): string
    {
        $labels = array_map(Permissions::roleLabel(...), $user->roleNames());
        $last = array_pop($labels);

        return $labels === [] ? (string) $last : implode(', ', $labels).' y '.$last;
    }

    /** El personal entra al panel; proveedores, vendedores y clientes, por la tienda. */
    public static function loginUrl(User $user): string
    {
        return $user->isStaff() ? url('/admin') : route('store.login');
    }
}
