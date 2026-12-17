<?php

namespace App\Support;

use GdImage;

/**
 * Reduce el peso de las fotos de producto sin bajar su resolución útil:
 * las convierte a WebP con calidad alta y solo achica las que pasan de {@see self::MAX_SIDE} píxeles
 * (más de lo que la tienda muestra en cualquier pantalla). Si el resultado no pesa menos, conserva el original.
 * Los GIF se dejan intactos porque pueden ser animados.
 */
class ImageOptimizer
{
    public const MAX_SIDE = 2000;

    public const QUALITY = 82;

    /**
     * @return array{body: string, extension: string, optimized: bool}
     */
    public static function optimize(string $body, string $extension): array
    {
        $original = ['body' => $body, 'extension' => $extension, 'optimized' => false];

        if ($extension === 'gif' || ! function_exists('imagewebp')) {
            return $original;
        }

        $image = @imagecreatefromstring($body);

        if (! $image instanceof GdImage) {
            return $original;
        }

        $image = self::applyOrientation($image, $body, $extension);
        $width = imagesx($image);
        $height = imagesy($image);
        $resized = false;

        if (max($width, $height) > self::MAX_SIDE) {
            $scale = self::MAX_SIDE / max($width, $height);
            $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);

            if ($scaled instanceof GdImage) {
                $image = $scaled;
                $resized = true;
            }
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $encoded = imagewebp($image, null, self::QUALITY);
        $webp = (string) ob_get_clean();

        if (! $encoded || $webp === '' || (! $resized && strlen($webp) >= strlen($body))) {
            return $original;
        }

        return ['body' => $webp, 'extension' => 'webp', 'optimized' => true];
    }

    /**
     * Versión liviana en WebP cuyo lado mayor no pasa de $maxSide (si la foto es más pequeña
     * no se agranda). Para las miniaturas y la foto grande de la ficha (D-54). Null si no se
     * puede leer la imagen o es un GIF (puede ser animado).
     */
    public static function resized(string $body, string $extension, int $maxSide, int $quality = 80): ?string
    {
        if ($extension === 'gif' || ! function_exists('imagewebp')) {
            return null;
        }

        $image = @imagecreatefromstring($body);

        if (! $image instanceof GdImage) {
            return null;
        }

        $image = self::applyOrientation($image, $body, $extension);
        $width = imagesx($image);
        $height = imagesy($image);

        if (max($width, $height) > $maxSide) {
            $scale = $maxSide / max($width, $height);
            $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            $image = $scaled instanceof GdImage ? $scaled : $image;
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $encoded = imagewebp($image, null, $quality);
        $webp = (string) ob_get_clean();

        return $encoded && $webp !== '' ? $webp : null;
    }

    /**
     * Las fotos de celular guardan el giro en EXIF; el WebP no lo conserva, así que se aplica antes.
     */
    private static function applyOrientation(GdImage $image, string $body, string $extension): GdImage
    {
        if ($extension !== 'jpg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($body));
        $angle = match ((int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
