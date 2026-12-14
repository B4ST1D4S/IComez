<div class="mx-auto max-w-7xl px-4 pt-8 sm:px-6 lg:px-8" x-data="{ filters: false }">
    @php($category = $this->category)
    @php($products = $this->products)
    @php($hasFilters = $search !== '' || $brand !== '' || $minPrice !== null || $maxPrice !== null || $onlyAvailable)

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            @if ($category?->parent)
                <a href="{{ route('store.category', $category->parent->slug) }}" class="text-sm font-medium text-volt-600 hover:text-volt-700" wire:navigate>← {{ $category->parent->name }}</a>
            @endif
            <h1 class="font-display text-3xl font-semibold tracking-tight sm:text-4xl">
                @if ($category)
                    {{ $category->name }}
                @elseif ($search !== '')
                    Resultados para <span class="brand-text">«{{ $search }}»</span>
                @else
                    Toda la tienda
                @endif
            </h1>
            <p class="mt-1 text-sm text-ink-500">{{ trans_choice('{0} Sin productos|{1} 1 producto|[2,*] :count productos', $products->total(), ['count' => number_format($products->total(), 0, ',', '.')]) }}</p>
        </div>

        <div class="flex items-center gap-2">
            <button type="button" class="btn-ghost py-2.5 lg:hidden" @click="filters = !filters"><x-heroicon-o-adjustments-horizontal class="size-5"/> Filtros</button>
            <label class="sr-only" for="sort">Ordenar por</label>
            <select id="sort" wire:model.live="sort" class="field w-auto py-2.5 pr-10">
                @foreach (\App\Livewire\Store\Catalog::SORTS as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if ($category && $category->children->isNotEmpty())
        <div class="mt-6 flex gap-2 overflow-x-auto pb-1">
            @foreach ($category->children as $child)
                <a href="{{ route('store.category', $child->slug) }}" wire:navigate class="shrink-0 rounded-full border border-ink-200 bg-surface px-4 py-2 text-sm font-medium text-ink-700 hover:border-volt-300 hover:text-volt-700">{{ $child->name }}</a>
            @endforeach
        </div>
    @endif

    <div class="mt-8 grid gap-8 lg:grid-cols-[15rem_1fr]">
        {{-- Filtros --}}
        <aside :class="filters ? 'block' : 'hidden lg:block'" class="st-filters space-y-7">
            <div>
                <label for="search" class="field-label">Buscar</label>
                <div class="relative">
                    <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-ink-400"/>
                    <input id="search" type="search" wire:model.live.debounce.400ms="search" placeholder="Nombre, marca o referencia" class="field pl-10">
                </div>
            </div>

            @if ($this->brands->isNotEmpty())
                <div>
                    <p class="field-label">Marca</p>
                    <div class="space-y-1">
                        <label class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm hover:bg-surface">
                            <input type="radio" wire:model.live="brand" value="" class="accent-volt-600"> Todas
                        </label>
                        @foreach ($this->brands as $item)
                            <label class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm hover:bg-surface" wire:key="brand-{{ $item->id }}">
                                <input type="radio" wire:model.live="brand" value="{{ $item->slug }}" class="accent-volt-600"> {{ $item->name }}
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <div>
                <p class="field-label">Precio</p>
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" min="0" step="1000" wire:model.live.debounce.600ms="minPrice" placeholder="Mínimo" class="field px-3" aria-label="Precio mínimo">
                    <input type="number" min="0" step="1000" wire:model.live.debounce.600ms="maxPrice" placeholder="Máximo" class="field px-3" aria-label="Precio máximo">
                </div>
            </div>

            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl bg-surface px-4 py-3 text-sm font-medium ring-1 ring-ink-100">
                Ocultar agotados
                <input type="checkbox" wire:model.live="onlyAvailable" class="size-4 accent-volt-600">
            </label>

            @if ($hasFilters)
                <button type="button" wire:click="clearFilters" class="text-sm font-semibold text-volt-600 hover:text-volt-700">Limpiar filtros</button>
            @endif
        </aside>

        {{-- Resultados --}}
        <div>
            <div wire:loading.delay.class="opacity-50" class="transition-opacity">
                @if ($products->isEmpty())
                    <div class="card px-8 py-16 text-center">
                        <x-heroicon-o-magnifying-glass class="mx-auto size-10 text-ink-300"/>
                        <p class="mt-4 font-display text-lg font-semibold">No encontramos productos</p>
                        <p class="mt-1 text-sm text-ink-500">Prueba con otras palabras o escríbenos: te ayudamos a conseguirlo.</p>
                        @if ($hasFilters)
                            <button type="button" wire:click="clearFilters" class="btn-ghost mt-6">Limpiar filtros</button>
                        @endif
                    </div>
                @else
                    <div class="st-catalog-grid grid grid-cols-2 gap-3 sm:gap-5 xl:grid-cols-3">
                        @foreach ($products as $product)
                            <x-store.product-card :product="$product" wire:key="product-{{ $product->id }}"/>
                        @endforeach
                    </div>
                    <x-load-more :paginator="$products" noun="productos"/>
                @endif
            </div>
        </div>
    </div>
</div>
