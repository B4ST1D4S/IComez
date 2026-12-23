<?php

namespace App\Support;

use App\Enums\StoreSectionType;
use App\Models\Product;
use App\Models\StoreSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Datos reales de ofertas para el tema Black Friday (ADR-019). Nada inventado: el descuento
 * sale del «precio antes» de cada variante y la cuenta regresiva solo existe si una sección
 * de promociones del inicio tiene fecha de fin.
 */
class StoreDeals
{
    public function __construct(private Storefront $storefront) {}

    /** Mayor descuento real publicado (en %), o null si no hay promociones. */
    public function maxDiscountPercent(): ?int
    {
        $max = $this->dealsQuery()
            ->get()
            ->map(fn (Product $product) => $this->discountOf($product))
            ->max();

        return $max !== null && $max > 0 ? (int) $max : null;
    }

    /** Fin de la promoción vigente (sección «Promociones» con fecha), si existe. */
    public function endsAt(): ?Carbon
    {
        $ends = StoreSection::query()
            ->visibleNow()
            ->where('type', StoreSectionType::OnSale->value)
            ->whereNotNull('ends_at')
            ->reorder('ends_at')
            ->value('ends_at');

        return $ends !== null ? Carbon::parse($ends) : null;
    }

    /**
     * Productos con más descuento, para la portada de ofertas.
     *
     * @return Collection<int, Product>
     */
    public function topDeals(int $limit = 4): Collection
    {
        return $this->dealsQuery()
            ->get()
            ->sortByDesc(fn (Product $product) => $this->discountOf($product))
            ->take($limit)
            ->values();
    }

    /**
     * Productos del recuadro de la portada Black Friday: las mayores ofertas; con temporada
     * activa, primero las ofertas de la temporada y, si no hay, los productos de temporada.
     *
     * @param  Collection<int, Product>  $heroProducts  Ya vienen con la temporada primero
     * @return Collection<int, Product>
     */
    public function showcase(Collection $heroProducts, int $limit = 4): Collection
    {
        // Lo agotado va al final y solo completa si faltan disponibles (D-65).
        $deals = $this->storefront->availableFirst($this->topDeals(max($limit, 12)), $limit);

        if ($this->storefront->seasonCategoryIds() === []) {
            return $deals->isNotEmpty() ? $deals : $heroProducts->take($limit);
        }

        $seasonDeals = $this->dealsQuery()->whereIn('products.category_id', $this->storefront->seasonCategoryIds())->get()
            ->sortByDesc(fn (Product $product) => $this->discountOf($product));
        $seasonProducts = $heroProducts->filter(fn (Product $product) => $this->storefront->isSeasonProduct($product));

        return $this->storefront->availableFirst($seasonDeals->merge($seasonProducts)->merge($deals)->merge($heroProducts)
            ->unique('id')->values(), $limit);
    }

    public function discountOf(Product $product): int
    {
        $price = $product->storePrice();
        $before = $product->storeCompareAtPrice();

        return $price !== null && $before !== null && $before > 0 ? (int) round(100 - ($price * 100 / $before)) : 0;
    }

    /** @return Builder<Product> */
    private function dealsQuery(): Builder
    {
        return $this->storefront->productQuery()
            ->whereHas('variants', fn (Builder $query) => $query->where('is_active', true)->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price'))
            ->limit(200);
    }
}
