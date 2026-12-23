@props(['count' => 0, 'activeOrders' => 0])
@php
    $storefront = app(\App\Support\Storefront::class);
    $help = \App\Support\WhatsApp::link($storefront->whatsappNumber(), 'Hola IComez, quiero hacer una consulta.');
    $account = auth()->user();
    $accountUrl = $account ? \App\Http\Controllers\Store\AuthController::homeFor($account) : route('store.login');
    $accountLabel = $account ? ($account->isStaff() ? 'Panel' : 'Mi cuenta') : 'Ingresar';
    // Varios roles (D-63): el botón de cuenta abre la lista de sus portales.
    $accountPlaces = $account ? \App\Http\Controllers\Store\AuthController::destinationsFor($account) : [];
    $items = [
        ['label' => 'Inicio', 'url' => route('store.home'), 'icon' => 'heroicon-o-home', 'active' => request()->routeIs('store.home')],
        ['label' => 'Tienda', 'url' => route('store.catalog'), 'icon' => 'heroicon-o-squares-2x2', 'active' => request()->routeIs('store.catalog', 'store.category', 'store.product')],
    ];
@endphp
{{--
    Navegación inferior en celular (la mayoría de clientes compra desde el celular):
    todo queda al alcance del pulgar. El botón central abre el pedido vivo (ADR-013).
--}}
<nav class="fixed inset-x-0 bottom-0 z-40 border-t border-ink-100 bg-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-xl lg:hidden" aria-label="Navegación principal">
    <div class="mx-auto grid h-16 max-w-md grid-cols-5 items-center text-[11px] font-medium">
        @foreach ($items as $item)
            <a href="{{ $item['url'] }}" wire:navigate @class(['flex flex-col items-center gap-1 py-1', 'text-volt-600' => $item['active'], 'text-ink-500' => ! $item['active']]) @if ($item['active']) aria-current="page" @endif>
                <x-dynamic-component :component="$item['icon']" class="size-6"/>{{ $item['label'] }}
            </a>
        @endforeach

        <button type="button" @click="open = true" class="flex flex-col items-center" aria-label="Ver tu pedido ({{ $count }} productos)">
            <span class="brand-gradient relative -mt-6 grid size-14 place-items-center rounded-full shadow-glow ring-4 ring-surface">
                <x-heroicon-s-bolt class="size-6"/>
                @if ($count > 0)
                    <span class="absolute -top-1 -right-1 grid min-w-5 place-items-center rounded-full bg-ink-950 px-1 text-[11px] leading-5 font-bold text-ink-50">{{ $count }}</span>
                @endif
                @if ($activeOrders > 0)
                    <span class="absolute -bottom-0.5 -left-0.5 flex size-4" aria-hidden="true">
                        <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex size-4 rounded-full border-2 border-surface bg-emerald-500"></span>
                    </span>
                @endif
            </span>
            <span class="mt-0.5 text-ink-700">{{ $count === 0 && $activeOrders > 0 ? 'En curso' : 'Pedido' }}</span>
        </button>

        @if ($help)
            <a href="{{ $help }}" target="_blank" rel="noopener" class="flex flex-col items-center gap-1 py-1 text-ink-500">
                <x-store.whatsapp-icon class="size-6"/>Ayuda
            </a>
        @else
            <span></span>
        @endif

        @if (count($accountPlaces) > 1)
            <div x-data="{ places: false }" @click.outside="places = false" class="relative flex justify-center">
                <button type="button" @click="places = ! places" :aria-expanded="places" class="flex flex-col items-center gap-1 py-1 text-ink-500" data-account-places>
                    <x-heroicon-o-user-circle class="size-6"/>Mis portales
                </button>
                <div x-cloak x-show="places" x-transition.origin.bottom.right class="absolute right-0 bottom-full mb-3 w-60 overflow-hidden rounded-2xl border border-ink-100 bg-surface p-1.5 text-sm shadow-xl">
                    @foreach ($accountPlaces as $place)
                        <a href="{{ $place['url'] }}" class="flex items-center gap-3 rounded-xl px-3 py-3 font-medium text-ink-800 hover:bg-ink-50">
                            <x-dynamic-component :component="$place['icon']" class="size-5 text-volt-600"/>{{ $place['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        @else
            <a href="{{ $accountUrl }}" @class(['flex flex-col items-center gap-1 py-1', 'text-volt-600' => request()->routeIs('store.account'), 'text-ink-500' => ! request()->routeIs('store.account')])>
                <x-heroicon-o-user-circle class="size-6"/>{{ $accountLabel }}
            </a>
        @endif
    </div>
</nav>
