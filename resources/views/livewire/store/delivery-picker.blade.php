<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    @php($zones = $this->zones)
    @php($zone = $this->zone)
    @if ($zones->isNotEmpty())
        <button type="button" @click="open = ! open" x-bind:aria-expanded="open"
                class="flex items-center gap-1.5 rounded-full py-1.5 pr-2.5 pl-2 text-left text-xs leading-tight text-ink-600 transition hover:bg-ink-100">
            <x-heroicon-o-map-pin class="size-5 shrink-0 text-volt-600"/>
            <span>
                <span class="block text-[11px] text-ink-400">Entregar en</span>
                <span class="block max-w-28 truncate font-semibold text-ink-900">{{ $zone?->name ?? 'Elige tu zona' }}</span>
            </span>
            <x-heroicon-m-chevron-down class="size-4 text-ink-400"/>
        </button>
        <div x-cloak x-show="open" x-transition.origin.top.left
             class="absolute top-full left-0 z-50 mt-2 w-72 overflow-hidden max-sm:fixed max-sm:inset-x-3 max-sm:top-14 max-sm:w-auto rounded-2xl border border-ink-100 bg-surface p-2 shadow-2xl">
            <p class="px-3 pt-2 pb-1 text-xs text-ink-500">Elige dónde lo recibes. El valor del domicilio lo ves al confirmar tu pedido.</p>
            @foreach ($zones as $item)
                <button type="button" wire:click="choose({{ $item->id }})" @click="open = false" wire:key="dz-{{ $item->id }}"
                        @class(['flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition hover:bg-ink-50', 'bg-volt-50' => $zone?->id === $item->id])>
                    <span>
                        <span class="block font-medium">{{ $item->name }}</span>
                        @if ($item->delivery_estimate)<span class="block text-xs text-ink-500">{{ $item->delivery_estimate }}</span>@endif
                    </span>
                    {{-- El valor del domicilio no se muestra aquí: se ve al confirmar el pedido (D-52). Solo se anuncia si es gratis. --}}
                    <span class="text-xs font-semibold whitespace-nowrap">
                        @if ($item->fee === 0)
                            <span class="text-emerald-700">Gratis</span>
                        @elseif ($item->free_shipping_from)
                            <span class="block font-normal text-emerald-700">gratis desde {{ \App\Support\Money::format($item->free_shipping_from) }}</span>
                        @endif
                    </span>
                </button>
            @endforeach
        </div>
    @endif
</div>
