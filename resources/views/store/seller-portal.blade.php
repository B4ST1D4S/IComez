@php
    /** @var \App\Models\User $user */
    $summary = $overview['summary'];
    $commissions = $overview['commissions'];
    $cop = fn (int $value) => '$'.number_format($value, 0, ',', '.');
    $rate = $overview['rate'] !== null ? rtrim(rtrim($overview['rate'], '0'), '.').' %' : null;
    $shareText = 'Mira lo que tengo para ti en IComez 👉 '.$overview['link'];
    $maxOrders = max([1, ...$overview['daily']['orders']]);
@endphp
<x-layouts::store title="Portal de vendedores" noindex>
    <div class="mx-auto max-w-5xl px-4 pt-6 pb-16 sm:px-6 sm:pt-10 lg:px-8">
        {{-- Encabezado --}}
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-volt-600">Hola, {{ str($user->name)->before(' ') }} 👋</p>
                <h1 class="mt-1 font-display text-2xl font-semibold tracking-tight sm:text-3xl">Tu panel de ventas</h1>
                <p class="mt-1 text-sm text-ink-500">
                    @if ($rate) Ganas <strong class="text-ink-800">{{ $rate }}</strong> de comisión {{ $overview['basis']->sellerText() }}. @else Tu % de comisión aún no está definido: pregúntale a IComez. @endif
                </p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('store.seller-portal.profile') }}" class="btn-ghost py-2"><x-heroicon-o-identification class="size-5"/> Mis datos</a>
                <form method="post" action="{{ route('store.logout') }}">
                    @csrf
                    <button type="submit" class="btn-ghost py-2"><x-heroicon-o-arrow-right-start-on-rectangle class="size-5"/> Salir</button>
                </form>
            </div>
        </div>

        @if (session('status'))
            <div class="mt-5 rounded-2xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
        @endif

        {{-- Enlace del vendedor --}}
        <section class="relative isolate keep-dark mt-6 overflow-hidden rounded-[1.75rem] bg-ink-950 p-5 text-white sm:p-8"
                 x-data="{ copied: false, link: @js($overview['link']), copy() { navigator.clipboard.writeText(this.link); this.copied = true; setTimeout(() => this.copied = false, 1800) } }">
            <div class="absolute -top-24 -right-16 -z-10 size-72 rounded-full bg-volt-600/40 blur-[90px]"></div>
            <div class="absolute -bottom-24 -left-16 -z-10 size-64 rounded-full bg-pulse-600/25 blur-[90px]"></div>
            <p class="eyebrow text-pulse-400">Tu enlace</p>
            <p class="mt-2 max-w-xl text-sm text-ink-300">Compártelo en tus estados, grupos y redes. Todo lo que compren en los próximos días después de entrar por aquí queda a tu nombre, y tu comisión se calcula sola.</p>
            <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center">
                <code class="flex-1 truncate rounded-2xl border border-white/15 bg-white/10 px-4 py-3 text-sm sm:text-base">{{ $overview['link'] }}</code>
                <div class="grid grid-cols-2 gap-2 sm:flex">
                    <button type="button" @click="copy()" class="btn bg-white text-ink-950 hover:bg-ink-100">
                        <x-heroicon-o-clipboard-document class="size-5" x-show="!copied"/><x-heroicon-o-check class="size-5" x-show="copied" x-cloak/>
                        <span x-text="copied ? '¡Copiado!' : 'Copiar'">Copiar</span>
                    </button>
                    <a href="{{ \App\Support\WhatsApp::share($shareText) }}" target="_blank" rel="noopener" class="btn-whatsapp"><x-store.whatsapp-icon class="size-5"/> Compartir</a>
                </div>
            </div>
            <p class="mt-3 text-xs text-ink-400">Tu código: <strong class="text-white">{{ $overview['code'] }}</strong>. Si tú haces el pedido con tu sesión iniciada, también queda a tu nombre.</p>
        </section>

        {{-- Periodo --}}
        <nav class="no-scrollbar -mx-4 mt-8 flex gap-2 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Periodo">
            @foreach ($periods as $key => $label)
                <a href="{{ route('store.seller-portal', ['periodo' => $key]) }}" wire:navigate
                   @class([
                       'shrink-0 rounded-full border px-3.5 py-1.5 text-sm font-medium whitespace-nowrap transition',
                       'border-selected bg-selected text-on-selected' => $key === $periodKey,
                       'border-ink-200 text-ink-600 hover:bg-ink-100 hover:text-ink-900' => $key !== $periodKey,
                   ])>{{ $label }}</a>
            @endforeach
        </nav>

        {{-- Cifras --}}
        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="card p-4 sm:p-5">
                <p class="text-xs text-ink-500 sm:text-sm">Ventas concretadas</p>
                <p class="mt-1 font-display text-xl font-semibold sm:text-2xl">{{ $cop($summary['revenue']) }}</p>
                <p class="mt-1 text-xs text-ink-400">{{ $summary['completed'] }} pedidos entregados</p>
            </div>
            <div class="card p-4 sm:p-5">
                <p class="text-xs text-ink-500 sm:text-sm">Pedidos</p>
                <p class="mt-1 font-display text-xl font-semibold sm:text-2xl">{{ $summary['placed'] }}</p>
                <p class="mt-1 text-xs text-ink-400">por {{ $cop($summary['placed_value']) }}</p>
            </div>
            <div class="card p-4 sm:p-5">
                <p class="text-xs text-ink-500 sm:text-sm">Visitas por tu enlace</p>
                <p class="mt-1 font-display text-xl font-semibold sm:text-2xl">{{ number_format($summary['visitors'], 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-ink-400">{{ $summary['conversion'] !== null ? str_replace('.', ',', $summary['conversion']).' % compró' : 'aún sin visitas' }}</p>
            </div>
            <div class="card p-4 sm:p-5">
                <p class="text-xs text-ink-500 sm:text-sm">Tu lugar</p>
                <p class="mt-1 font-display text-xl font-semibold sm:text-2xl">
                    @if ($overview['ranking']) #{{ $overview['ranking']['position'] }} <span class="text-sm font-normal text-ink-400">de {{ $overview['ranking']['of'] }}</span> @else — @endif
                </p>
                <p class="mt-1 text-xs text-ink-400">{{ $overview['ranking'] && $overview['ranking']['position'] === 1 ? '¡Vas de primero! 🏆' : 'ranking de vendedores' }}</p>
            </div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-5">
            {{-- Comisiones --}}
            <section class="card p-5 lg:col-span-2">
                <h2 class="font-display text-lg font-semibold">Tus comisiones</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between rounded-2xl bg-pulse-50 px-4 py-3">
                        <dt class="font-medium text-ink-700">Por cobrar</dt>
                        <dd class="font-display text-lg font-semibold text-ink-900">{{ $cop($commissions['due']) }}</dd>
                    </div>
                    <div class="flex items-center justify-between px-1">
                        <dt class="text-ink-500">En camino <span class="text-xs">(pedidos aún no entregados)</span></dt>
                        <dd class="font-semibold">{{ $cop($commissions['pending']) }}</dd>
                    </div>
                    <div class="flex items-center justify-between px-1">
                        <dt class="text-ink-500">Ya pagadas</dt>
                        <dd class="font-semibold">{{ $cop($commissions['paid']) }}</dd>
                    </div>
                </dl>
                <p class="mt-4 text-xs leading-relaxed text-ink-400">La comisión pasa a «por cobrar» sola cuando el pedido se entrega y se paga. Si se cancela, se anula.@if ($overview['basis'] === \App\Enums\CommissionBasis::Profit) La ganancia es lo que le queda a la tienda después de costos, gastos, IVA, descuentos y envío; «en camino» es un estimado.@endif</p>
            </section>

            {{-- Pedidos por día --}}
            <section class="card p-5 lg:col-span-3">
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="font-display text-lg font-semibold">Pedidos por día</h2>
                    <p class="text-xs text-ink-400">{{ $period->label }}</p>
                </div>
                <div class="mt-5 flex h-32 items-end gap-[3px]" role="img" aria-label="Pedidos por día en el periodo">
                    @foreach ($overview['daily']['orders'] as $index => $count)
                        <div class="group relative flex-1 rounded-t-md {{ $count > 0 ? 'progress-gradient' : 'bg-ink-100' }}"
                             style="height: {{ $count > 0 ? max(8, round($count * 100 / $maxOrders)) : 4 }}%"
                             title="{{ \Carbon\Carbon::parse($overview['daily']['dates'][$index])->format('d/m') }}: {{ $count }} pedidos"></div>
                    @endforeach
                </div>
                @if ($overview['top_products'] !== [])
                    <p class="mt-5 text-xs font-semibold tracking-[0.14em] text-ink-500 uppercase">Lo que más vendes</p>
                    <ul class="mt-2 space-y-1.5 text-sm">
                        @foreach ($overview['top_products'] as $product)
                            <li class="flex justify-between gap-3"><span class="truncate">{{ $product['name'] }}</span><span class="shrink-0 font-semibold">{{ $product['units'] }} und.</span></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        {{-- Productos para compartir --}}
        @if ($products->isNotEmpty())
            <section class="mt-10">
                <div class="flex items-end justify-between gap-3">
                    <div>
                        <p class="eyebrow">Para compartir hoy</p>
                        <h2 class="mt-1 font-display text-xl font-semibold">Productos con tu enlace</h2>
                    </div>
                    <a href="{{ route('store.catalog') }}" class="text-sm font-medium text-volt-600">Ver tienda →</a>
                </div>
                <p class="mt-1 text-sm text-ink-500">En cualquier producto de la tienda verás el botón «Compartir con mi enlace».</p>
                <div class="no-scrollbar -mx-4 mt-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4">
                    @foreach ($products as $product)
                        @php($productLink = $referrals->productLink($user, $product))
                        <div class="card w-44 shrink-0 snap-start overflow-hidden sm:w-auto"
                             x-data="{ copied: false }">
                            <div class="aspect-square bg-ink-100">
                                @if ($image = $product->primaryImage())
                                    <img src="{{ $image->thumbUrl() }}" alt="{{ $product->name }}" loading="lazy" class="size-full object-cover">
                                @endif
                            </div>
                            <div class="p-3">
                                <p class="line-clamp-2 text-sm font-medium leading-snug">{{ $product->name }}</p>
                                @if ($price = $product->storePrice())
                                    <p class="mt-1 text-sm font-semibold">{{ $cop($price) }}</p>
                                @endif
                                <div class="mt-2 grid grid-cols-2 gap-1.5">
                                    <button type="button" class="btn-ghost justify-center px-2 py-1.5 text-xs"
                                            @click="navigator.clipboard.writeText(@js($productLink)); copied = true; setTimeout(() => copied = false, 1500)">
                                        <span x-text="copied ? '¡Listo!' : 'Copiar'">Copiar</span>
                                    </button>
                                    <a href="{{ \App\Support\WhatsApp::share($product->name.($price ? ' a '.$cop($price) : '').' 👉 '.$productLink) }}" target="_blank" rel="noopener"
                                       class="btn-whatsapp justify-center px-2 py-1.5 text-xs">WhatsApp</a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Pedidos --}}
        <section class="mt-10">
            <div class="flex items-end justify-between gap-3">
                <h2 class="font-display text-xl font-semibold">Tus pedidos</h2>
                @if ($orders->isNotEmpty())
                    <a href="{{ route('store.seller-portal.export') }}" class="btn-ghost py-2 text-sm"><x-heroicon-o-arrow-down-tray class="size-4"/> Excel</a>
                @endif
            </div>
            @if ($orders->isEmpty())
                <div class="card mt-4 p-6 text-center text-sm text-ink-500">Aún no hay pedidos con tu enlace. ¡Compártelo y aparecerán aquí!</div>
            @else
                <ul class="mt-4 space-y-2">
                    @foreach ($orders as $order)
                        <li class="card flex items-center gap-3 p-4">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold">{{ $order->code }} · {{ \App\Domain\Sellers\SellerDashboard::customerFirstName($order) }}</p>
                                <p class="mt-0.5 text-xs text-ink-500">{{ $order->placed_at->timezone('America/Bogota')->format('d/m/Y') }} · {{ $order->shipping_zone_name }} · {{ $order->items_count }} {{ $order->items_count === 1 ? 'producto' : 'productos' }}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-semibold">{{ $cop($order->subtotal - $order->discount_total) }}</p>
                                <p class="mt-0.5 text-xs">
                                    <span class="text-ink-500">{{ $order->status->getLabel() }}</span>
                                    @if ($order->commission && $order->commission->amount > 0)
                                        · <span class="font-medium text-volt-600">{{ $cop($order->commission->amount) }}</span>
                                    @endif
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts::store>
