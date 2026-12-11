<?php

namespace App\Domain\Storefront\Actions;

use App\Models\Category;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/**
 * Categoría de temporada (p. ej. juguetería en diciembre): en «Todo» sus productos salen
 * más al principio, intercalados con los de las demás categorías, y queda primera en la
 * fila de categorías. La página de inicio no cambia. Con null se quita la temporada.
 */
final class SetSeasonCategory
{
    public function handle(Organization $organization, ?Category $category): void
    {
        DB::transaction(function () use ($organization, $category): void {
            $organization->update(['season_category_id' => $category?->id]);

            // Primera en la fila de categorías (solo las principales tienen orden propio ahí).
            if ($category !== null && $category->parent_id === null) {
                $first = (int) Category::query()->whereNull('parent_id')->whereKeyNot($category->id)->min('sort_order');
                $category->update(['sort_order' => min($category->sort_order, $first - 1)]);
            }
        });
    }
}
