@props([
    /** Paginador de Laravel (LengthAwarePaginator). */
    'paginator',
    /** Qué se lista, para el texto: «productos», «guías»… */
    'noun' => 'registros',
])
{{--
    Lista continua (D-42): al acercarse al final carga sola la siguiente tanda; el botón
    queda por si el navegador no detecta el desplazamiento.
--}}
@if ($paginator && $paginator->hasMorePages())
    <div class="mt-8 flex flex-col items-center gap-2" wire:key="load-more-{{ $paginator->count() }}"
         x-data x-intersect.margin.600px="$wire.loadMore()">
        <button type="button" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore"
                class="inline-flex items-center gap-2 rounded-full border border-ink-200 px-5 py-2.5 text-sm font-medium text-ink-700 transition hover:border-ink-300 hover:bg-ink-50">
            <span wire:loading.remove wire:target="loadMore">Continuar con los siguientes {{ $noun }}</span>
            <span wire:loading wire:target="loadMore">Cargando…</span>
            <x-heroicon-o-arrow-down class="size-4 animate-bounce" wire:loading.remove wire:target="loadMore"/>
        </button>
        <p class="text-xs text-ink-500">Viendo {{ number_format($paginator->count(), 0, ',', '.') }} de {{ number_format($paginator->total(), 0, ',', '.') }}</p>
    </div>
@endif
