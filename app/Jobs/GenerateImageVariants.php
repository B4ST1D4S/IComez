<?php

namespace App\Jobs;

use App\Models\ProductImage;
use App\Support\ImageOptimizer;
use App\Support\MediaStorage;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Crea las versiones livianas de una foto de producto (D-54): miniatura WebP de 600 px y,
 * si la original es pesada o muy grande, una foto de 1400 px para la ficha. La original queda
 * intacta. Si la foto no se puede leer (o es GIF) se marca como revisada para no reintentarla
 * siempre; la tienda sigue mostrando la original.
 */
class GenerateImageVariants implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const THUMB_SIDE = 600;

    public const LARGE_SIDE = 1400;

    /** Por debajo de este peso una original WebP ya sirve como foto grande. */
    private const LIGHT_BYTES = 350 * 1024;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public int $imageId) {}

    public function uniqueId(): string
    {
        return (string) $this->imageId;
    }

    public function handle(): void
    {
        $image = ProductImage::query()->find($this->imageId);

        if ($image === null || $image->variants_generated_at !== null) {
            return;
        }

        $disk = Storage::disk(MediaStorage::DISK);

        try {
            $body = $disk->get($image->path);
        } catch (Throwable $exception) {
            $body = null;
            Log::warning('No se pudo leer la foto para crear sus versiones', ['image' => $image->id, 'error' => $exception->getMessage()]);
        }

        $extension = strtolower(pathinfo($image->path, PATHINFO_EXTENSION));
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $base = trim(dirname($image->path), './').'/v/'.pathinfo($image->path, PATHINFO_FILENAME);
        $thumbPath = null;
        $largePath = null;

        if (is_string($body) && $body !== '') {
            $size = @getimagesizefromstring($body);
            $longest = is_array($size) ? max($size[0], $size[1]) : 0;

            if (($thumb = ImageOptimizer::resized($body, $extension, self::THUMB_SIDE, 78)) !== null) {
                $thumbPath = $base.'-'.self::THUMB_SIDE.'.webp';
                $disk->put($thumbPath, $thumb, ['visibility' => MediaStorage::uploadVisibility()]);
            }

            $heavy = $extension !== 'webp' || strlen($body) > self::LIGHT_BYTES || $longest > self::LARGE_SIDE;

            if ($heavy && ($large = ImageOptimizer::resized($body, $extension, self::LARGE_SIDE, 82)) !== null && strlen($large) < strlen($body)) {
                $largePath = $base.'-'.self::LARGE_SIDE.'.webp';
                $disk->put($largePath, $large, ['visibility' => MediaStorage::uploadVisibility()]);
            }
        }

        // Sin eventos ni cambio de «actualizado»: solo guarda dónde quedaron las versiones.
        ProductImage::query()->whereKey($image->id)->where('path', $image->path)->toBase()->update([
            'thumb_path' => $thumbPath,
            'large_path' => $largePath,
            'variants_generated_at' => now(),
        ]);
    }
}
