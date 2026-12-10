<?php

namespace App\Domain\Catalog;

use App\Models\Category;
use App\Models\Delivery;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Shipment;
use App\Models\StoreSection;
use App\Support\ImageOptimizer;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pasa los archivos guardados en el disco local a Cloudflare R2 (ADR-010).
 * Las fotos se aligeran con {@see ImageOptimizer} en el camino (WebP, misma resolución): la versión liviana
 * queda en R2 y también en el disco local, para que la tienda local siga viéndolas. Los originales nunca se borran.
 * Es seguro repetirlo: lo que ya está en R2 no se vuelve a subir.
 */
class MediaMigrator
{
    public const SOURCE_PUBLIC = 'public';

    public const SOURCE_PRIVATE = 'local';

    public const TARGET_PUBLIC = 'r2-media';

    public const TARGET_PRIVATE = 'r2-private';

    /** Los WebP ya vienen livianos (sincronización nueva): se copian sin volver a comprimir. */
    private const OPTIMIZABLE = ['jpg', 'jpeg', 'png'];

    /** @var array{uploaded: int, optimized: int, skipped: int, missing: int, failed: int, bytes_before: int, bytes_after: int} */
    public array $totals = ['uploaded' => 0, 'optimized' => 0, 'skipped' => 0, 'missing' => 0, 'failed' => 0, 'bytes_before' => 0, 'bytes_after' => 0];

    /** @var list<string> */
    public array $missingPaths = [];

    /** @var array<string, string> Ruta => motivo de las que no se pudieron subir (se reintentan al volver a correr el comando). */
    public array $failedPaths = [];

    public function countPublicImages(): int
    {
        return ProductImage::query()->count();
    }

    public function __construct(private bool $dryRun = false) {}

    /**
     * Fotos y videos públicos: productos, categorías y secciones de la tienda.
     *
     * @param  (callable(string): void)|null  $progress
     */
    public function migratePublic(?callable $progress = null): void
    {
        ProductImage::query()->orderBy('id')->chunkById(200, function ($images) use ($progress): void {
            foreach ($images as $image) {
                $this->attempt((string) $image->path, fn () => $this->moveImage($image, 'path'));
                $progress && $progress($image->path);
            }
        });

        foreach ([Category::class, StoreSection::class] as $model) {
            $model::withoutGlobalScopes()->whereNotNull('image_path')->orderBy('id')
                ->each(fn (Model $record) => $this->attempt((string) $record->getAttribute('image_path'), fn () => $this->moveImage($record, 'image_path')));
        }

        Product::withoutGlobalScopes()->whereNotNull('video_path')->orderBy('id')
            ->each(fn (Product $product) => $this->attempt((string) $product->video_path, fn () => $this->copy((string) $product->video_path, self::SOURCE_PUBLIC, self::TARGET_PUBLIC)));
    }

    /**
     * Comprobantes de pago, fotos y firmas de entrega y guías de envío: se copian tal cual al bucket privado.
     */
    public function migratePrivate(): void
    {
        $paths = collect()
            ->merge(Delivery::withoutGlobalScopes()->pluck('photo_path'))
            ->merge(Delivery::withoutGlobalScopes()->pluck('signature_path'))
            ->merge(Payment::withoutGlobalScopes()->pluck('evidence_path'))
            ->merge(Shipment::withoutGlobalScopes()->pluck('guide_path'))
            ->filter()->unique();

        foreach ($paths as $path) {
            $this->attempt((string) $path, fn () => $this->copy((string) $path, self::SOURCE_PRIVATE, self::TARGET_PRIVATE));
        }
    }

    /**
     * Un archivo que falla (red, permisos) no detiene la migración: se anota y se sigue con el siguiente.
     */
    private function attempt(string $path, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $exception) {
            $this->totals['failed']++;
            $this->failedPaths[$path] = Str::limit($exception->getMessage(), 160);
        }
    }

    private function moveImage(Model $record, string $column): void
    {
        $path = (string) $record->getAttribute($column);
        $source = Storage::disk(self::SOURCE_PUBLIC);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! in_array($extension, self::OPTIMIZABLE, true)) {
            $this->copy($path, self::SOURCE_PUBLIC, self::TARGET_PUBLIC);

            return;
        }

        $webpPath = substr($path, 0, -strlen($extension)).'webp';

        if ($source->exists($webpPath)) {
            $this->copy($webpPath, self::SOURCE_PUBLIC, self::TARGET_PUBLIC);
            $this->updatePath($record, $column, $webpPath);

            return;
        }

        if (! $source->exists($path)) {
            $this->markMissing($path);

            return;
        }

        $body = (string) $source->get($path);
        $result = ImageOptimizer::optimize($body, $extension === 'jpeg' ? 'jpg' : $extension);
        $newPath = $result['optimized'] ? $webpPath : $path;

        if ($result['optimized'] && ! $this->dryRun) {
            $source->put($newPath, $result['body']);
        }

        $this->totals['optimized'] += $result['optimized'] ? 1 : 0;
        $this->upload($newPath, $result['body'], strlen($body), self::TARGET_PUBLIC);
        $this->updatePath($record, $column, $newPath);
    }

    private function copy(string $path, string $sourceDisk, string $targetDisk): void
    {
        $source = Storage::disk($sourceDisk);

        if (! $source->exists($path)) {
            $this->markMissing($path);

            return;
        }

        $body = (string) $source->get($path);
        $this->upload($path, $body, strlen($body), $targetDisk);
    }

    private function upload(string $path, string $body, int $originalBytes, string $targetDisk): void
    {
        $target = $this->target($targetDisk);

        if ($target->exists($path)) {
            $this->totals['skipped']++;

            return;
        }

        if (! $this->dryRun) {
            $target->put($path, $body);
        }

        $this->totals['uploaded']++;
        $this->totals['bytes_before'] += $originalBytes;
        $this->totals['bytes_after'] += strlen($body);
    }

    private function updatePath(Model $record, string $column, string $newPath): void
    {
        if ($this->dryRun || $record->getAttribute($column) === $newPath) {
            return;
        }

        // Sin eventos ni historial: es un cambio técnico de ubicación, no una edición del catálogo.
        $record->newQueryWithoutScopes()->whereKey($record->getKey())->update([$column => $newPath]);
        $record->setAttribute($column, $newPath);
    }

    private function target(string $disk): Filesystem
    {
        return Storage::disk($disk);
    }

    private function markMissing(string $path): void
    {
        $this->totals['missing']++;
        $this->missingPaths[] = $path;
    }
}
