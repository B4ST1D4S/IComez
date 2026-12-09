{{-- Inicio armado con las secciones del panel (ADR-015): Tienda → Inicio de la tienda. --}}
<x-layouts::store>
    @forelse ($sections as $item)
        @include('store.sections.'.match ($item['section']->type) {
            \App\Enums\StoreSectionType::Hero => 'hero',
            \App\Enums\StoreSectionType::Banner => 'banner',
            \App\Enums\StoreSectionType::Benefits => 'benefits',
            \App\Enums\StoreSectionType::Categories => 'categories',
            default => 'products',
        }, ['section' => $item['section'], 'products' => $item['products']])
    @empty
        <section class="mx-auto mt-20 max-w-3xl px-4 text-center">
            <div class="card px-8 py-14">
                <x-heroicon-o-sparkles class="mx-auto size-10 text-volt-500"/>
                <h2 class="mt-4 font-display text-2xl font-semibold">Estamos preparando el catálogo</h2>
                <p class="mt-2 text-ink-500">Muy pronto encontrarás aquí los mejores productos. Mientras tanto, escríbenos y te ayudamos a conseguir lo que buscas.</p>
            </div>
        </section>
    @endforelse
</x-layouts::store>
