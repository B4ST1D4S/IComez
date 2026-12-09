{{-- Accesos a categorías (ADR-015). --}}
@if ($categories->isNotEmpty())
    <section class="st-cats mx-auto mt-14 max-w-7xl px-4 sm:mt-20 sm:px-6 lg:px-8">
        <div class="flex items-end justify-between gap-4">
            <div>
                @if ($eyebrow = $section->displayEyebrow())<p class="eyebrow">{{ $eyebrow }}</p>@endif
                <h2 class="st-heading mt-3 font-display text-2xl font-semibold tracking-tight sm:text-3xl">{{ $section->displayTitle() }}</h2>
            </div>
            <a href="{{ route('store.catalog') }}" class="text-sm font-semibold text-volt-600 hover:text-volt-700" wire:navigate>Ver todo →</a>
        </div>
        <div class="st-cats-grid no-scrollbar -mx-4 mt-6 flex gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-5">
            @foreach ($categories->take(max(1, $section->item_limit)) as $category)
                <a href="{{ route('store.category', $category->slug) }}" wire:navigate
                   class="st-cat group flex min-w-40 items-center justify-between gap-3 rounded-card border border-ink-200/70 bg-surface px-5 py-5 text-sm font-semibold shadow-soft transition hover:-translate-y-0.5 hover:border-volt-200">
                    <span class="st-cat-icon hidden"><x-dynamic-component :component="\App\Support\CategoryIcon::for($category->name)" class="size-6"/></span>
                    <span class="st-cat-name">{{ $category->name }}</span>
                    <x-heroicon-m-arrow-up-right class="size-4 text-ink-300 transition group-hover:text-volt-600"/>
                </a>
            @endforeach
        </div>
    </section>
@endif
