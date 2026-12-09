<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Canal de venta del pedido (sección 15). Fuera de la web se registran desde el panel. */
enum SalesChannel: string implements HasLabel
{
    case Web = 'web';
    case WhatsApp = 'whatsapp';
    case Facebook = 'facebook';
    case Marketplace = 'marketplace';
    case Instagram = 'instagram';
    case OtherSocial = 'other_social';
    case Direct = 'direct';
    case Admin = 'admin';

    public function getLabel(): string
    {
        return match ($this) {
            self::Web => 'Tienda web',
            self::WhatsApp => 'WhatsApp',
            self::Facebook => 'Facebook',
            self::Marketplace => 'Facebook Marketplace',
            self::Instagram => 'Instagram',
            self::OtherSocial => 'Otras redes',
            self::Direct => 'Venta directa',
            self::Admin => 'Registro administrativo',
        };
    }
}
