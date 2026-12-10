<?php

namespace App\Support;

/**
 * Almacenamientos de archivos de IComez (ADR-010):
 *  - «media»: fotos y videos públicos del catálogo. Local en desarrollo; bucket público de R2 en la nube.
 *  - «private»: comprobantes, fotos y firmas de entrega, guías. Nunca tienen URL pública.
 * El cambio a R2 se hace solo con variables de entorno (MEDIA_DISK=r2, PRIVATE_DISK=r2).
 */
class MediaStorage
{
    public const DISK = 'media';

    public const PRIVATE_DISK = 'private';

    /**
     * Visibilidad con la que se suben las fotos y videos públicos. En el disco local deben quedar públicos
     * para servirse por /storage; R2 no acepta la ACL pública, así que allí se suben privados y se publican
     * por el dominio del bucket (media.icomez.co).
     */
    public static function uploadVisibility(): string
    {
        return config('filesystems.disks.'.self::DISK.'.driver') === 'local' ? 'public' : 'private';
    }
}
