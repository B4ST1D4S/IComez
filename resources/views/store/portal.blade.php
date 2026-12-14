@php
    $copy = $portal === 'seller'
        ? ['title' => 'Portal de vendedores', 'icon' => 'heroicon-o-megaphone', 'text' => 'Muy pronto: tu enlace personal para compartir productos, tus clientes, tus ventas y tus comisiones en un solo lugar.']
        : ['title' => 'Portal de proveedores', 'icon' => 'heroicon-o-building-storefront', 'text' => 'Muy pronto: actualizar tus productos, precios y disponibilidad directamente, y ver tus pedidos.'];
@endphp
<x-layouts::store :title="$copy['title']" noindex>
    <div class="mx-auto max-w-4xl px-4 pt-10 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-volt-600">Hola, {{ \Illuminate\Support\Str::of($user->name)->before(' ') }} 👋</p>
                <h1 class="mt-1 font-display text-3xl font-semibold tracking-tight">{{ $copy['title'] }}</h1>
                @if ($portal === 'supplier' && $user->supplier)
                    <p class="mt-1 text-sm text-ink-500">{{ $user->supplier->name }} · {{ $user->supplier->code }}</p>
                @endif
            </div>
            <form method="post" action="{{ route('store.logout') }}">
                @csrf
                <button type="submit" class="btn-ghost py-2.5"><x-heroicon-o-arrow-right-start-on-rectangle class="size-5"/> Cerrar sesión</button>
            </form>
        </div>

        <div class="mt-8 grid gap-4 sm:grid-cols-2">
            @foreach ($stats as $label => $value)
                <div class="card p-6">
                    <p class="text-sm text-ink-500">{{ $label }}</p>
                    <p class="mt-2 font-display text-3xl font-semibold">{{ is_int($value) ? number_format($value, 0, ',', '.') : $value }}</p>
                </div>
            @endforeach
        </div>

        @if ($portal === 'supplier' && $user->supplier)
            @php($pendingPrices = app(\App\Domain\CatalogSync\SupplierPrices::class)->pendingCount($user->supplier))
            <a href="{{ route('store.supplier-portal.prices') }}" class="card mt-4 flex items-center justify-between gap-4 p-6 transition hover:border-volt-500">
                <div>
                    <p class="font-display text-lg font-semibold">Registrar mis precios</p>
                    <p class="mt-1 text-sm text-ink-500">Costo, precio sugerido y disponibilidad de tus productos, como en una hoja de Excel.</p>
                </div>
                <span class="btn-primary shrink-0 py-2.5">
                    @if ($pendingPrices > 0)
                        {{ $pendingPrices }} sin precio
                    @else
                        Abrir
                    @endif
                </span>
            </a>
            {{-- Mini módulo de guías: entregas que despacha el proveedor (D-36). --}}
            <a href="{{ route('store.supplier-portal.dispatches') }}" class="card mt-4 flex items-center justify-between gap-4 p-6 transition hover:border-volt-500">
                <div>
                    <p class="font-display text-lg font-semibold">Mis guías de despacho</p>
                    <p class="mt-1 text-sm text-ink-500">Entregas que despachas tú: datos del cliente, valor a cobrar y lo que transfieres a IComez.</p>
                </div>
                <span class="btn-primary shrink-0 py-2.5">Abrir</span>
            </a>
        @endif

        <section class="relative isolate keep-dark mt-6 overflow-hidden rounded-[1.75rem] bg-ink-950 p-8 text-white">
            <div class="absolute -top-20 -right-10 -z-10 size-64 rounded-full bg-volt-600/40 blur-[90px]"></div>
            <x-dynamic-component :component="$copy['icon']" class="size-8 text-pulse-400"/>
            <h2 class="mt-4 font-display text-xl font-semibold">Estamos construyendo tu portal</h2>
            <p class="mt-2 max-w-xl text-ink-300">{{ $copy['text'] }}</p>
            @if ($wa = \App\Support\WhatsApp::link(app(\App\Support\Storefront::class)->whatsappNumber(), 'Hola IComez, soy '.$user->name.' y tengo una consulta.'))
                <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn-whatsapp mt-6"><x-store.whatsapp-icon class="size-5"/> Escríbenos por WhatsApp</a>
            @endif
        </section>
    </div>
</x-layouts::store>
