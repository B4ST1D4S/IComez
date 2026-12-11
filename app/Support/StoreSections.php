<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Enums\StoreSectionType;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StoreSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

/**
 * Arma el inicio de la tienda con las secciones del administrador (ADR-015). Si todavía
 * no hay ninguna, usa un inicio sugerido. Las secciones de productos sin resultados no
 * se muestran (por ejemplo, «Promociones» si no hay productos con precio antes).
 */
class StoreSections
{
    public function __construct(private Storefront $storefront) {}

    /**
     * Secciones listas para pintar, cada una con sus productos.
     *
     * @return BaseCollection<int, array{section: StoreSection, products: Collection<int, Product>}>
     */
    public function forHome(): BaseCollection
    {
        $sections = StoreSection::query()->visibleNow()->with('category')->get();

        if (! StoreSection::query()->exists()) {
            $sections = new Collection(array_map(fn (array $attributes) => new StoreSection($attributes), self::suggested()));
        }

        $shown = [];

        return $sections
            ->map(function (StoreSection $section) use (&$shown): array {
                $products = $section->type->showsProducts() ? $this->products($section, $shown) : new Collection;
                array_push($shown, ...$products->modelKeys());

                return ['section' => $section, 'products' => $products];
            })
            ->reject(fn (array $item) => $item['section']->type->showsProducts() && $item['products']->isEmpty())
            ->values();
    }

    /**
     * Inicio sugerido (el administrador lo puede cargar y luego editar).
     *
     * @return list<array<string, mixed>>
     */
    public static function suggested(): array
    {
        return [
            ['type' => StoreSectionType::Hero, 'sort_order' => 10, 'subtitle' => 'Elige, pide en un minuto y paga solo cuando confirmamos que tu producto está listo. Entrega en Cali y alrededores.', 'button_label' => 'Ver la tienda'],
            ['type' => StoreSectionType::Benefits, 'sort_order' => 20],
            ['type' => StoreSectionType::OnSale, 'sort_order' => 30, 'item_limit' => 8],
            ['type' => StoreSectionType::Trending, 'sort_order' => 40, 'item_limit' => 8],
            ['type' => StoreSectionType::Categories, 'sort_order' => 50, 'item_limit' => 10],
            ['type' => StoreSectionType::NewArrivals, 'sort_order' => 60, 'item_limit' => 8],
        ];
    }

    /**
     * @param  list<int>  $exclude  Productos ya mostrados más arriba (no se repiten).
     * @return Collection<int, Product>
     */
    public function products(StoreSection $section, array $exclude = []): Collection
    {
        $limit = max(1, min(24, $section->item_limit));
        $query = $this->storefront->productQuery();

        if ($section->type !== StoreSectionType::Manual && $exclude !== []) {
            $query->whereNotIn('products.id', $exclude);
        }

        return match ($section->type) {
            StoreSectionType::NewArrivals => $query->latest('published_at')->limit($limit)->get(),
            StoreSectionType::Featured => $this->storefront->seasonFirst($query->where('is_featured', true))->latest('published_at')->limit($limit)->get(),
            StoreSectionType::OnSale => $query->whereHas('variants', fn (Builder $variants) => $variants->where('is_active', true)
                ->whereNotNull('price')->whereColumn('compare_at_price', '>', 'price'))->latest('published_at')->limit($limit)->get(),
            StoreSectionType::Category => $section->category === null ? new Collection : $query
                ->whereIn('category_id', $this->storefront->categoryTreeIds($section->category))
                ->latest('published_at')->limit($limit)->get(),
            StoreSectionType::Manual => $this->inOrder($query, $section->product_ids ?? [], $limit),
            StoreSectionType::Trending => $this->trendingWithSeason($query, $limit),
            default => new Collection,
        };
    }

    /**
     * «Lo más pedido» con temporada activa: primero lo más pedido de la temporada (y, si
     * faltan, sus destacados y novedades); después, lo más pedido del resto.
     *
     * @param  Builder<Product>  $query
     * @return Collection<int, Product>
     */
    private function trendingWithSeason(Builder $query, int $limit): Collection
    {
        $seasonIds = $this->storefront->seasonCategoryIds();

        if ($seasonIds === []) {
            return $this->trending($query, $limit);
        }

        $season = $this->trending((clone $query)->whereIn('products.category_id', $seasonIds), $limit);

        if ($season->count() >= $limit) {
            return $season;
        }

        $rest = $this->trending((clone $query)->whereNotIn('products.id', $season->modelKeys()), $limit - $season->count());

        return $season->merge($rest)->values();
    }

    /**
     * Más pedidos en 30 días (unidades de pedidos no cancelados). Si aún hay pocas
     * ventas, se completa con destacados y novedades para que la sección no quede vacía.
     *
     * @param  Builder<Product>  $query
     * @return Collection<int, Product>
     */
    private function trending(Builder $query, int $limit): Collection
    {
        $ranking = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
            ->where('orders.placed_at', '>=', now()->subDays(30))
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->groupBy('product_variants.product_id')
            ->orderByDesc(DB::raw('sum(order_items.quantity)'))
            ->limit($limit * 2)
            ->pluck('product_variants.product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $products = $this->inOrder(clone $query, $ranking, $limit);

        if ($products->count() < $limit) {
            $fill = (clone $query)->whereNotIn('products.id', $products->modelKeys())
                ->orderByDesc('is_featured')->latest('published_at')->limit($limit - $products->count())->get();
            $products = $products->merge($fill);
        }

        return $products->values();
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array<int, mixed>  $ids
     * @return Collection<int, Product>
     */
    private function inOrder(Builder $query, array $ids, int $limit): Collection
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));

        if ($ids === []) {
            return new Collection;
        }

        $found = $query->whereIn('products.id', $ids)->get()->keyBy('id');

        return new Collection(collect($ids)->map(fn (int $id) => $found->get($id))->filter()->take($limit)->values()->all());
    }
}
