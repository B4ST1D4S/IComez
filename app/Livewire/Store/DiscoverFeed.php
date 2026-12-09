<?php

namespace App\Livewire\Store;

use App\Models\Product;
use App\Support\SocialSettings;
use App\Support\Storefront;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «Descubre» (ADR-020): catálogo en formato de feed vertical, un producto por pantalla.
 * Se desliza hacia arriba; las fotos se pasan de lado; doble toque = «me gusta».
 * Usa el mismo pedido vivo para comprar y los mismos productos publicados de la tienda.
 *
 * @property-read Collection<int, Product> $products
 */
#[Layout('layouts::store')]
class DiscoverFeed extends Component
{
    private const PAGE = 6;

    private const MAX = 120;

    /** Producto con el que empieza el feed (enlace compartido o «ver en Descubre»). */
    #[Url(as: 'producto')]
    public string $start = '';

    #[Locked]
    public int $limit = self::PAGE;

    public function mount(): void
    {
        abort_unless(app(SocialSettings::class)->feedEnabled(), 404);
    }

    public function loadMore(): void
    {
        $this->limit = min(self::MAX, $this->limit + self::PAGE);
        unset($this->products);
    }

    /** @return Collection<int, Product> */
    #[Computed]
    public function products(): Collection
    {
        $first = $this->start !== '' ? $this->query()->where('slug', $this->start)->first() : null;

        $rest = $this->query()
            ->when($first, fn (Builder $query) => $query->whereKeyNot($first->id))
            ->orderByDesc('is_featured')
            ->latest('published_at')
            ->limit($this->limit)
            ->get();

        return $first !== null ? $rest->prepend($first)->values() : $rest;
    }

    public function hasMore(): bool
    {
        return $this->limit < self::MAX && $this->products->count() >= $this->limit;
    }

    public function render(): View
    {
        return view('livewire.store.discover-feed')
            ->title('Descubre')
            ->layoutData(['title' => 'Descubre', 'description' => 'Desliza y descubre productos con entrega en Cali.']);
    }

    /** @return Builder<Product> */
    private function query(): Builder
    {
        return app(Storefront::class)->productQuery()->whereHas('images');
    }
}
