{{-- Guardados para después (ADR-020): sin cuenta quedan en este dispositivo; con cuenta, en la cuenta. --}}
<x-layouts::store title="Mis guardados" noindex>
    <div class="mx-auto max-w-7xl px-4 pt-8 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="eyebrow">Para tu próxima compra</p>
                <h1 class="mt-3 font-display text-3xl font-semibold tracking-tight sm:text-4xl">Mis guardados</h1>
                <p class="mt-1 text-sm text-ink-500">
                    {{ trans_choice('{0} Aún no guardas productos|{1} 1 producto guardado|[2,*] :count productos guardados', $products->count(), ['count' => $products->count()]) }}
                    @guest · <a href="{{ route('store.login') }}" class="font-medium text-volt-600 underline">Ingresa</a> para tenerlos en todos tus dispositivos.@endguest
                </p>
            </div>
            @if (app(\App\Support\SocialSettings::class)->feedEnabled())
                <a href="{{ route('store.discover') }}" wire:navigate class="btn-ghost"><x-heroicon-o-play-circle class="size-5"/> Descubrir más</a>
            @endif
        </div>

        @if ($products->isEmpty())
            <div class="card mt-8 flex flex-col items-center px-6 py-14 text-center">
                <span class="grid size-16 place-items-center rounded-2xl bg-volt-50 text-volt-600"><x-heroicon-o-bookmark class="size-8"/></span>
                <p class="mt-4 font-display text-lg font-semibold">Guarda lo que te guste</p>
                <p class="mt-1 max-w-sm text-sm text-ink-500">Toca el ícono de guardar en cualquier producto y lo encuentras aquí cuando quieras comprarlo.</p>
                <a href="{{ route('store.catalog') }}" wire:navigate class="btn-primary mt-6">Ir a la tienda</a>
            </div>
        @else
            <div class="st-catalog-grid mt-8 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                @foreach ($products as $product)
                    <x-store.product-card :product="$product" wire:key="saved-{{ $product->id }}"/>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts::store>
