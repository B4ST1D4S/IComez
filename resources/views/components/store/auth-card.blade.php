@props(['title', 'subtitle' => null, 'pageTitle' => null])
<x-layouts::store :title="$pageTitle ?? $title" noindex>
    <div class="mx-auto grid max-w-5xl items-center gap-10 px-4 pt-12 sm:px-6 lg:grid-cols-[1fr_26rem] lg:px-8">
        <div class="hidden lg:block">
            <div class="relative isolate overflow-hidden keep-dark rounded-[1.75rem] bg-ink-950 p-10 text-white">
                <div class="absolute -top-24 -right-16 -z-10 size-72 rounded-full bg-volt-600/40 blur-[90px]"></div>
                <div class="absolute -bottom-24 -left-16 -z-10 size-64 rounded-full bg-pulse-500/25 blur-[90px]"></div>
                <x-store.logo dark size="lg"/>
                <h2 class="mt-8 font-display text-3xl leading-tight font-semibold">Compra más rápido y no te pierdas ninguna promoción.</h2>
                <ul class="mt-8 space-y-4 text-sm text-ink-300">
                    <li class="flex gap-3"><x-heroicon-o-bolt class="size-5 shrink-0 text-pulse-400"/> Tus datos listos en el checkout: pide en segundos.</li>
                    <li class="flex gap-3"><x-heroicon-o-gift class="size-5 shrink-0 text-pulse-400"/> Promociones y precios para clientes preferenciales.</li>
                    <li class="flex gap-3"><x-heroicon-o-truck class="size-5 shrink-0 text-pulse-400"/> El seguimiento de todos tus pedidos en un solo lugar.</li>
                </ul>
            </div>
        </div>

        <div class="card p-7 sm:p-9">
            <h1 class="font-display text-2xl font-semibold tracking-tight">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-1 text-sm text-ink-500">{{ $subtitle }}</p>
            @endif

            @if (session('status'))
                <div class="mt-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
            @endif

            <div class="mt-6">{{ $slot }}</div>
        </div>
    </div>
</x-layouts::store>
