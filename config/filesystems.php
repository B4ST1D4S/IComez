<?php

/**
 * Conexión a Cloudflare R2 (compatible con S3). R2 no acepta archivos con ACL pública:
 * todo se sube como privado y las fotos se publican por el dominio del bucket (R2_MEDIA_URL).
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
$r2Disk = fn (?string $bucket, array $extra = []): array => [
    'driver' => 's3',
    'key' => env('R2_ACCESS_KEY_ID'),
    'secret' => env('R2_SECRET_ACCESS_KEY'),
    'region' => 'auto',
    'bucket' => $bucket,
    'endpoint' => env('R2_ENDPOINT'),
    'use_path_style_endpoint' => true,
    'visibility' => 'private',
    'throw' => true,
    'report' => true,
    // Sin tiempo límite una conexión colgada puede esperar para siempre; con esto falla y se reintenta.
    'http' => ['connect_timeout' => 10, 'timeout' => 60],
    'retries' => 3,
] + $extra;

$r2Media = $r2Disk(env('R2_MEDIA_BUCKET'), ['url' => env('R2_MEDIA_URL')]);
$r2Private = $r2Disk(env('R2_PRIVATE_BUCKET'));

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
         * Fotos y videos públicos del catálogo (productos, categorías, secciones de la tienda).
         * En local usan storage/app/public; en la nube, el bucket público de R2 (MEDIA_DISK=r2).
         */
        'media' => env('MEDIA_DISK', 'local') === 'r2' ? $r2Media : [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
         * Archivos privados: comprobantes de pago, fotos y firmas de entrega, guías de envío.
         * En local usan storage/app/private; en la nube, el bucket privado de R2 (PRIVATE_DISK=r2).
         */
        'private' => env('PRIVATE_DISK', 'local') === 'r2' ? $r2Private : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Enlaces firmados y temporales (nunca públicos), en una ruta propia para no chocar con el disco «local».
            'serve' => true,
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/archivos-privados',
            'throw' => false,
            'report' => false,
        ],

        /* Destinos fijos en R2, usados por el comando que migra los archivos (icomez:media-to-r2). */
        'r2-media' => $r2Media,
        'r2-private' => $r2Private,

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
