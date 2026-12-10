<?php

namespace App\Models;

use App\Enums\StoreSectionType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\MediaStorage;
use Database\Factories\StoreSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Sección del inicio de la tienda (ADR-015): portada, banners, promociones, novedades,
 * tendencia… El administrador las ordena, activa y programa por fechas.
 *
 * @property int $id
 * @property int $organization_id
 * @property StoreSectionType $type
 * @property ?string $eyebrow
 * @property ?string $title
 * @property ?string $subtitle
 * @property ?string $button_label
 * @property ?string $button_url
 * @property ?string $image_path
 * @property ?int $category_id
 * @property ?list<int> $product_ids
 * @property int $item_limit
 * @property ?Carbon $starts_at
 * @property ?Carbon $ends_at
 * @property bool $is_active
 * @property int $sort_order
 * @property-read ?Category $category
 */
#[Fillable([
    'type', 'eyebrow', 'title', 'subtitle', 'button_label', 'button_url', 'image_path',
    'category_id', 'product_ids', 'item_limit', 'starts_at', 'ends_at', 'is_active', 'sort_order',
])]
class StoreSection extends Model
{
    /** @use HasFactory<StoreSectionFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /** Disco público: las imágenes de banners se ven en la tienda. */
    public const IMAGE_DISK = MediaStorage::DISK;

    /** @var array<string, mixed> */
    protected $attributes = ['item_limit' => 8, 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'type' => StoreSectionType::class,
            'product_ids' => 'array',
            'item_limit' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Activas y dentro de sus fechas, en el orden del administrador. */
    public function scopeVisibleNow(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function displayTitle(): ?string
    {
        return filled($this->title) ? $this->title : $this->type->defaultTitle();
    }

    public function displayEyebrow(): ?string
    {
        return filled($this->eyebrow) ? $this->eyebrow : $this->type->defaultEyebrow();
    }

    public function imageUrl(): ?string
    {
        return $this->image_path !== null ? Storage::disk(self::IMAGE_DISK)->url($this->image_path) : null;
    }
}
