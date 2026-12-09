<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Categoría con jerarquía configurable (sección 9). Nunca se programan en el código:
 * las iniciales vienen de un seeder editable.
 *
 * @property int $id
 * @property int $organization_id
 * @property ?int $parent_id
 * @property string $name
 * @property string $slug
 * @property bool $is_active
 * @property ?string $margin_percent
 * @property ?string $tax_rate
 * @property ?string $image_path
 * @property ?string $description
 * @property ?string $seo_title
 * @property ?string $seo_description
 * @property-read ?Category $parent
 */
#[Fillable([
    'parent_id', 'name', 'slug', 'description', 'image_path', 'sort_order', 'is_active',
    'margin_percent', 'tax_rate', 'seo_title', 'seo_description',
])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'margin_percent' => 'decimal:4',
            'tax_rate' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order');
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @param Builder<Category> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<Category> $query */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    /** Margen propio o heredado de la categoría padre más cercana que lo tenga. */
    public function resolvedMarginPercent(): ?string
    {
        return $this->resolveUpwards('margin_percent');
    }

    /** IVA de venta propio o heredado. */
    public function resolvedTaxRate(): ?string
    {
        return $this->resolveUpwards('tax_rate');
    }

    /** Nombre con la ruta completa, ej. "Tecnología › Audio". */
    public function fullName(): string
    {
        return $this->parent ? $this->parent->fullName().' › '.$this->name : $this->name;
    }

    private function resolveUpwards(string $attribute): ?string
    {
        $category = $this;
        $visited = [];

        while ($category !== null && ! in_array($category->id, $visited, true)) {
            if ($category->{$attribute} !== null) {
                return (string) $category->{$attribute};
            }

            $visited[] = $category->id;
            $category = $category->parent;
        }

        return null;
    }
}
