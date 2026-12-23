<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Organization;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Consultas compartidas de la tienda pública. Solo expone productos visibles
 * (publicados o agotados) y nunca carga costos para mostrarlos.
 */
class Storefront
{
    /** @var Collection<int, Category>|null */
    private ?Collection $categories = null;

    /** @var ?list<int> */
    private ?array $seasonIds = null;

    public function organization(): ?Organization
    {
        return app(CurrentOrganization::class)->get();
    }

    /** Categoría de temporada (sus productos salen más al principio en «Todo»), si está activa. */
    public function seasonCategory(): ?Category
    {
        $id = $this->organization()?->season_category_id;

        return $id === null ? null : Category::query()->active()->find($id);
    }

    /**
     * Ids de la categoría de temporada y sus subcategorías (vacío si no hay temporada).
     *
     * @return list<int>
     */
    public function seasonCategoryIds(): array
    {
        return $this->seasonIds ??= ($season = $this->seasonCategory()) === null ? [] : $this->categoryTreeIds($season);
    }

    /**
     * Pone primero los productos de temporada (antes de cualquier otro orden de la consulta).
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function seasonFirst(Builder $query): Builder
    {
        $ids = $this->seasonCategoryIds();

        if ($ids === []) {
            return $query;
        }

        return $query->orderByRaw('case when products.category_id in ('.implode(',', array_fill(0, count($ids), '?')).') then 0 else 1 end', $ids);
    }

    public function isSeasonProduct(Product $product): bool
    {
        return in_array($product->category_id, $this->seasonCategoryIds(), true);
    }

    public function whatsappNumber(): ?string
    {
        return $this->organization()?->whatsapp_number;
    }

    /**
     * Productos listos para mostrarse en tarjetas (imágenes y variantes con precio).
     *
     * @return Builder<Product>
     */
    public function productQuery(): Builder
    {
        return Product::query()
            ->visibleInStore()
            ->whereHas('variants', fn (Builder $query) => $query->where('is_active', true)->whereNotNull('price'))
            ->with([
                'images',
                'brand',
                'category',
                // El proveedor solo aporta su abreviatura (marca de agua de la tarjeta), nunca costos.
                'variants' => fn ($query) => $query->where('is_active', true)->whereNotNull('price')->with('offers.supplier:id,organization_id,short_code'),
            ]);
    }

    /**
     * Categorías principales activas con al menos un producto visible (directo o en subcategorías).
     *
     * @return Collection<int, Category>
     */
    public function navigationCategories(): Collection
    {
        return $this->categories ??= Category::query()
            ->active()
            ->roots()
            ->with(['children' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Ids de la categoría y todas sus subcategorías activas.
     *
     * @return list<int>
     */
    public function categoryTreeIds(Category $category): array
    {
        $ids = [$category->id];
        $frontier = [$category->id];

        while ($frontier !== []) {
            $frontier = Category::query()->active()->whereIn('parent_id', $frontier)->whereNotIn('id', $ids)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    /**
     * Los disponibles primero y los agotados al final, sin cambiar el orden entre ellos (D-64):
     * en la portada lo agotado solo completa si no hay suficientes disponibles.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    public function availableFirst(Collection $products, ?int $limit = null): Collection
    {
        $sorted = $products->partition(fn (Product $product) => $product->isAvailableInStore());
        $ordered = $sorted[0]->merge($sorted[1])->values();

        return $limit === null ? $ordered : $ordered->take($limit)->values();
    }
}
