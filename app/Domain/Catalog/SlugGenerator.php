<?php

namespace App\Domain\Catalog;

use App\Models\Category;
use App\Models\Product;
use Closure;
use Illuminate\Support\Str;

/**
 * Genera slugs únicos por organización para URLs amigables de la tienda.
 */
class SlugGenerator
{
    /** Incluye productos eliminados (soft delete) para no reutilizar sus URLs. */
    public function forProduct(string $name, ?int $ignoreId = null): string
    {
        return $this->unique($name, fn (string $slug): bool => Product::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists());
    }

    public function forCategory(string $name, ?int $ignoreId = null): string
    {
        return $this->unique($name, fn (string $slug): bool => Category::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists());
    }

    /**
     * @param  Closure(string): bool  $exists
     */
    private function unique(string $name, Closure $exists): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $suffix = 2;

        while ($exists($slug)) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
