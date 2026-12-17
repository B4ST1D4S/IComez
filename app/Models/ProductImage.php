<?php

namespace App\Models;

use App\Jobs\GenerateImageVariants;
use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Imagen de producto. La primera según sort_order es la principal.
 * Cada foto tiene versiones livianas (D-54): miniatura (600 px) y grande (1400 px); mientras no
 * existan se usa la original.
 *
 * @property ?string $thumb_path
 * @property ?string $large_path
 * @property ?Carbon $variants_generated_at
 */
#[Fillable(['product_variant_id', 'path', 'alt', 'sort_order'])]
class ProductImage extends Model
{
    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['sort_order' => 0];

    protected function casts(): array
    {
        return ['variants_generated_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Foto nueva o reemplazada: se crean sus versiones livianas en segundo plano.
        static::saved(function (ProductImage $image): void {
            if ($image->wasRecentlyCreated || $image->wasChanged('path')) {
                if (! $image->wasRecentlyCreated) {
                    $image->forceFill(['thumb_path' => null, 'large_path' => null, 'variants_generated_at' => null])->saveQuietly();
                }

                GenerateImageVariants::dispatch($image->id)->afterCommit();
            }
        });
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** Foto para verla en grande (ficha): la versión de 1400 px o, si no existe, la original. */
    public function url(): string
    {
        return Storage::disk(MediaStorage::DISK)->url($this->large_path ?? $this->path);
    }

    /** Miniatura liviana para tarjetas, listas y el panel; si aún no existe, la foto grande. */
    public function thumbUrl(): string
    {
        return Storage::disk(MediaStorage::DISK)->url($this->thumb_path ?? $this->large_path ?? $this->path);
    }

    /** Archivo original tal como se subió. */
    public function originalUrl(): string
    {
        return Storage::disk(MediaStorage::DISK)->url($this->path);
    }
}
