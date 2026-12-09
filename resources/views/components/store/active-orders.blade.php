@props([
    /** @var \Illuminate\Support\Collection<int, \App\Models\Order> */
    'orders',
    /** Versión corta (cuando el pedido vivo ya tiene productos). */
    'compact' => false,
])
{{--
    Pedidos en curso del cliente (aún sin entregar): se ven desde el rayo como en una app,
    con su paso actual, avance y acceso directo al seguimiento. Con sesión, enlace al historial.
--}}
<section {{ $attributes->class('space-y-2') }} aria-label="Pedidos en curso">
    <div class="flex items-center justify-between">
        <h3 class="flex items-center gap-2 text-xs font-semibold tracking-wide text-ink-500 uppercase">
            <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex size-2 rounded-full bg-emerald-500"></span></span>
            {{ $orders->count() === 1 ? 'Pedido en curso' : 'Pedidos en curso' }}
        </h3>
        @auth
            <a href="{{ route('store.account') }}#pedidos" class="text-xs font-semibold text-volt-600">Historial de compras</a>
        @endauth
    </div>
    <ul class="space-y-2">
        @foreach ($orders as $order)
            @php($step = $order->trackingStep())
            <li wire:key="active-order-{{ $order->id }}">
                <a href="{{ $order->trackingUrl() }}" wire:navigate
                   class="flex items-center gap-3 rounded-2xl border border-ink-100 p-3 transition hover:border-volt-400 hover:bg-volt-50/40">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-volt-50 text-volt-600">
                        <x-dynamic-component :component="match ($step) { 0 => 'heroicon-o-inbox-arrow-down', 1 => 'heroicon-o-check-badge', 2 => 'heroicon-o-archive-box', default => 'heroicon-o-truck' }" class="size-5"/>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="font-mono text-sm font-semibold">{{ $order->code }}</span>
                            <span class="text-xs font-semibold text-volt-600">{{ \App\Models\Order::TRACKING_STEPS[$step] }}</span>
                        </span>
                        @unless ($compact)
                            <span class="mt-0.5 block text-xs text-ink-500">{{ \App\Support\Money::format($order->total) }} · {{ $order->placed_at?->timezone('America/Bogota')->format('d/m/Y') }}</span>
                        @endunless
                        <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-ink-100" aria-hidden="true">
                            <span class="progress-gradient block h-full rounded-full" style="width: {{ $order->trackingProgress() }}%"></span>
                        </span>
                    </span>
                    <x-heroicon-m-chevron-right class="size-5 shrink-0 text-ink-400"/>
                </a>
            </li>
        @endforeach
    </ul>
</section>
