<?php

namespace App\Livewire\Store;

use App\Livewire\Concerns\LoadsMoreOnScroll;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\Storefront;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Catálogo con búsqueda, filtros y orden. Los filtros viven en la URL para poder
 * compartir y volver atrás. Sirve /tienda y /categoria/{slug}.
 */
#[Layout('layouts::store')]
class Catalog extends Component
{
    use LoadsMoreOnScroll, WithPagination;

    public const SORTS = [
        'relevancia' => 'Destacados',
        'nuevos' => 'Más nuevos',
        'menor-precio' => 'Menor precio',
        'mayor-precio' => 'Mayor precio',
    ];

    /**
     * En la mezcla de «Todo», cuánto se adelantan los productos de temporada y los
     * destacados (menor = más al principio; 1 = sin ventaja).
     */
    public const SEASON_WEIGHT = '0.35';

    public const FEATURED_WEIGHT = '0.7';

    #[Locked]
    public ?string $categorySlug = null;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'marca', except: '')]
    public string $brand = '';

    #[Url(as: 'orden', except: 'relevancia')]
    public string $sort = 'relevancia';

    #[Url(as: 'min', except: null)]
    public ?int $minPrice = null;

    #[Url(as: 'max', except: null)]
    public ?int $maxPrice = null;

    #[Url(as: 'disponibles', except: false)]
    public bool $onlyAvailable = false;

    public function mount(?string $slug = null): void
    {
        $this->categorySlug = $slug;

        if ($slug !== null && $this->category() === null) {
            abort(404);
        }

        if (! array_key_exists($this->sort, self::SORTS)) {
            $this->sort = 'relevancia';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'brand', 'sort', 'minPrice', 'maxPrice', 'onlyAvailable'], true)) {
            $this->resetPage();
            $this->resetLoadedChunks();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'brand', 'minPrice', 'maxPrice', 'onlyAvailable']);
        $this->sort = 'relevancia';
        $this->resetPage();
        $this->resetLoadedChunks();
    }

    #[Computed]
    public function category(): ?Category
    {
        return $this->categorySlug === null ? null : Category::query()->active()->where('slug', $this->categorySlug)
            ->with(['parent', 'children' => fn ($query) => $query->where('is_active', true)])
            ->first();
    }

    /** @return Collection<int, Brand> */
    #[Computed]
    public function brands(): Collection
    {
        return Brand::query()
            ->whereIn('id', $this->baseQuery()->select('brand_id')->whereNotNull('brand_id'))
            ->orderBy('name')
            ->get();
    }

    /** @return LengthAwarePaginator<int, Product> */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        $query = $this->baseQuery();
        $search = trim($this->search);

        if ($search !== '') {
            $terms = preg_split('/\s+/', mb_substr($search, 0, 80)) ?: [];

            foreach ($terms as $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $q) => $q
                    ->where('name', 'ilike', $like)
                    ->orWhere('code', 'ilike', $like)
                    ->orWhere('short_description', 'ilike', $like)
                    ->orWhereHas('brand', fn (Builder $b) => $b->where('name', 'ilike', $like))
                    ->orWhereHas('variants', fn (Builder $v) => $v->where('sku', 'ilike', $like)));
            }
        }

        if ($this->brand !== '') {
            $query->whereHas('brand', fn (Builder $q) => $q->where('slug', $this->brand));
        }

        $priceSubquery = DB::raw('(select min(pv.price) from product_variants pv where pv.product_id = products.id and pv.is_active and pv.price is not null)');

        if ($this->minPrice !== null) {
            $query->where($priceSubquery, '>=', max(0, $this->minPrice));
        }

        if ($this->maxPrice !== null) {
            $query->where($priceSubquery, '<=', max(0, $this->maxPrice));
        }

        if ($this->onlyAvailable) {
            $query->where('status', 'published');
        }

        // Orden de la vitrina (D-53): con «Destacados» los productos con puesto van primero.
        if ($this->sort === 'relevancia') {
            $query->rankedFirst();
        }

        match (true) {
            $this->sort === 'nuevos' => $query->latest('published_at'),
            $this->sort === 'menor-precio' => $query->orderBy($priceSubquery),
            $this->sort === 'mayor-precio' => $query->orderByDesc($priceSubquery),
            $this->showsMix($search) => $this->mixed($query),
            default => $query->orderByDesc('is_featured')->latest('published_at'),
        };

        return $query->orderBy('id')->paginate($this->loadedPerPage(24));
    }

    public function render(): View
    {
        $category = $this->category();

        if ($category !== null) {
            $title = $category->seo_title ?: $category->name;
            $description = $category->seo_description ?: $category->description;
        } else {
            $title = $this->search !== '' ? "Resultados para «{$this->search}»" : 'Tienda';
            $description = null;
        }

        return view('livewire.store.catalog')
            ->title($title)
            ->layoutData(['title' => $title, 'description' => $description]);
    }

    /** «Todo» sin búsqueda ni filtros: los productos van mezclados entre categorías. */
    private function showsMix(string $search): bool
    {
        return $this->categorySlug === null && $search === '' && $this->brand === ''
            && $this->minPrice === null && $this->maxPrice === null;
    }

    /**
     * Mezcla al azar estable durante el día (las páginas no repiten ni saltan productos).
     * Los de la categoría de temporada (y sus subcategorías) y los destacados tienden a
     * salir primero, pero siempre intercalados con las demás categorías.
     *
     * @param  Builder<Product>  $query
     */
    private function mixed(Builder $query): void
    {
        $storefront = app(Storefront::class);
        $season = $storefront->seasonCategory();
        $seasonIds = $season === null ? [0] : $storefront->categoryTreeIds($season);
        $placeholders = implode(',', array_fill(0, count($seasonIds), '?'));

        $query->orderByRaw(
            '(abs(hashtext(products.id::text || ?)::bigint) % 1000)::numeric'
            ." * (case when products.category_id in ({$placeholders}) then ".self::SEASON_WEIGHT.' else 1 end)'
            .' * (case when products.is_featured then '.self::FEATURED_WEIGHT.' else 1 end)',
            [':'.now()->toDateString(), ...$seasonIds],
        );
    }

    /** @return Builder<Product> */
    private function baseQuery(): Builder
    {
        $query = app(Storefront::class)->productQuery();
        $category = $this->category();

        if ($category !== null) {
            $query->whereIn('category_id', app(Storefront::class)->categoryTreeIds($category));
        }

        return $query;
    }
}
