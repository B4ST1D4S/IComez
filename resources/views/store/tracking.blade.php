@use('App\Support\Money')
@php
    /** @var \App\Models\Order $order */
@endphp
<x-layouts::store :title="'Pedido '.$order->code" noindex>
    <div class="mx-auto max-w-4xl px-4 pt-10 sm:px-6 lg:px-8">
        @if ($justPlaced || $justUpdated)
            <section class="relative isolate keep-dark overflow-hidden rounded-[1.75rem] bg-ink-950 px-6 py-10 text-center text-white sm:px-12">
                <div class="absolute -top-24 left-1/2 -z-10 h-64 w-[40rem] -translate-x-1/2 rounded-full bg-volt-600/40 blur-[90px]"></div>
                <span class="brand-gradient mx-auto grid size-14 place-items-center rounded-2xl shadow-glow"><x-heroicon-o-check class="size-8"/></span>
                <h1 class="mt-5 font-display text-3xl font-semibold tracking-tight">{{ $justUpdated ? '¡Sumamos tus productos!' : '¡Recibimos tu pedido!' }}</h1>
                <p class="mx-auto mt-3 max-w-lg text-ink-300">Tu número es <strong class="text-white">{{ $order->code }}</strong>. Confirmamos la disponibilidad y te escribimos por WhatsApp antes de cobrarte.</p>
                @if ($whatsappUrl)
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="btn-whatsapp mt-7 px-7 py-3.5 text-base"><x-store.whatsapp-icon class="size-5"/> Enviar mi pedido por WhatsApp</a>
                    <p class="mt-3 text-xs text-ink-400">Así lo atendemos más rápido. Guarda esta página para seguir tu pedido.</p>
                @endif
            </section>
        @else
            <p class="text-sm font-medium text-ink-500">Seguimiento de pedido</p>
            <h1 class="mt-1 font-display text-3xl font-semibold tracking-tight">{{ $order->code }}</h1>
            <p class="mt-1 text-sm text-ink-500">Realizado el {{ $order->placed_at->timezone('America/Bogota')->translatedFormat('j \d\e F \d\e Y, g:i a') }}</p>
        @endif

        @if ($canAddMore)
            <a href="{{ route('store.catalog') }}" wire:navigate class="mt-6 flex items-center gap-4 rounded-2xl border border-pulse-200 bg-pulse-50 p-4 text-sm text-ink-800 transition hover:border-pulse-400">
                <span class="brand-gradient grid size-10 shrink-0 place-items-center rounded-xl"><x-heroicon-o-plus class="size-5"/></span>
                <span class="flex-1"><strong>¿Olvidaste algo?</strong> Mientras confirmamos, lo que agregues se suma a este pedido <strong>sin otro envío</strong> y sin volver a escribir tus datos.</span>
                <x-heroicon-m-arrow-right class="size-5 shrink-0 text-ink-400"/>
            </a>
        @endif

        {{-- Estado: se actualiza solo mientras la página está abierta. --}}
        <livewire:store.tracking-status :token="$order->tracking_token" />

        {{-- Detalle --}}
        <div class="mt-6 grid gap-6 md:grid-cols-[1.4fr_1fr]">
            <section class="card p-6">
                <h2 class="font-display text-lg font-semibold">Productos</h2>
                <ul class="mt-4 divide-y divide-ink-100">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between gap-4 py-3 text-sm">
                            <span><span class="font-semibold">{{ $item->quantity }} ×</span> {{ $item->displayName() }}</span>
                            <span class="font-medium whitespace-nowrap">{{ Money::format($item->line_total) }}</span>
                        </li>
                    @endforeach
                </ul>
                <dl class="mt-3 space-y-2 border-t border-ink-100 pt-4 text-sm">
                    <div class="flex justify-between"><dt class="text-ink-600">Subtotal</dt><dd>{{ Money::format($order->subtotal) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-600">Envío</dt><dd>{{ $order->shipping_fee === 0 ? 'Gratis' : Money::format($order->shipping_fee) }}</dd></div>
                    <div class="flex justify-between border-t border-ink-100 pt-3 text-base font-semibold"><dt>Total</dt><dd class="font-display">{{ Money::format($order->total) }}</dd></div>
                </dl>
            </section>

            <section class="card p-6 text-sm">
                <h2 class="font-display text-lg font-semibold">Entrega</h2>
                <p class="mt-4 font-medium">{{ $order->customer_name }}</p>
                <p class="mt-1 text-ink-600">{{ $order->address }}@if ($order->address_details), {{ $order->address_details }}@endif</p>
                <p class="text-ink-600">{{ $order->neighborhood ? $order->neighborhood.' · ' : '' }}{{ $order->shipping_zone_name }}</p>
                @if (! $justPlaced && $whatsappUrl)
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="btn-whatsapp mt-6 w-full"><x-store.whatsapp-icon class="size-5"/> Preguntar por mi pedido</a>
                @endif
            </section>
        </div>
    </div>
</x-layouts::store>
