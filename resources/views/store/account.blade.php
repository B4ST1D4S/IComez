@use('App\Support\Money')
<x-layouts::store title="Mi cuenta" noindex>
    <div class="mx-auto max-w-5xl px-4 pt-10 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-volt-600">Hola, {{ \Illuminate\Support\Str::of($user->name)->before(' ') }} 👋</p>
                <h1 class="mt-1 font-display text-3xl font-semibold tracking-tight">Mi cuenta</h1>
                @if ($customer)
                    <p class="mt-1 text-sm text-ink-500">Cliente {{ $customer->code }}</p>
                @endif
            </div>
            <form method="post" action="{{ route('store.logout') }}">
                @csrf
                <button type="submit" class="btn-ghost py-2.5"><x-heroicon-o-arrow-right-start-on-rectangle class="size-5"/> Cerrar sesión</button>
            </form>
        </div>

        @if (session('status'))
            <div class="mt-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        <div class="mt-8 grid gap-6 lg:grid-cols-[1.5fr_1fr]">
            <section id="pedidos" class="card scroll-mt-24 p-6">
                <h2 class="font-display text-lg font-semibold">Mis pedidos</h2>
                @if ($orders->isEmpty())
                    <div class="py-10 text-center">
                        <x-heroicon-o-shopping-bag class="mx-auto size-10 text-ink-300"/>
                        <p class="mt-3 text-sm text-ink-500">Aún no tienes pedidos hechos con tu cuenta.</p>
                        <a href="{{ route('store.catalog') }}" class="btn-dark mt-5" wire:navigate>Ir a la tienda</a>
                    </div>
                @else
                    <ul class="mt-4 divide-y divide-ink-100">
                        @foreach ($orders as $order)
                            <li>
                                <a href="{{ $order->trackingUrl() }}" class="flex items-center justify-between gap-4 py-4 hover:bg-ink-50/60">
                                    <div>
                                        <p class="font-mono text-sm font-semibold">{{ $order->code }}</p>
                                        <p class="text-xs text-ink-500">{{ $order->placed_at->timezone('America/Bogota')->format('d/m/Y') }} · {{ $order->items_count }} producto(s)</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-semibold">{{ Money::format($order->total) }}</p>
                                        <span class="chip bg-ink-100 text-ink-700">{{ $order->status->getLabel() }}</span>
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-4 text-xs text-ink-400">Los pedidos que hiciste sin cuenta siguen disponibles en su enlace de seguimiento.</p>
            </section>

            <div class="space-y-6">
                @if ($bonuses->isNotEmpty())
                    <section id="bonos" class="card scroll-mt-24 border-emerald-200 p-6" data-account-bonuses>
                        <h2 class="flex items-center gap-2 font-display text-lg font-semibold"><x-heroicon-o-gift class="size-5 text-emerald-600"/> Mis bonos</h2>
                        <ul class="mt-3 space-y-2">
                            @foreach ($bonuses as $bonus)
                                <li class="flex items-center justify-between gap-3 rounded-xl bg-emerald-50 px-3 py-2.5 text-sm text-emerald-800">
                                    <span>
                                        <span class="block font-semibold">{{ Money::format($bonus->amount) }} de descuento</span>
                                        <span class="block text-xs opacity-80">
                                            {{ $bonus->min_purchase ? 'En compras desde '.Money::format($bonus->min_purchase) : 'En tu próxima compra' }}@if ($bonus->expires_at) · vence el {{ $bonus->expires_at->format('d/m/Y') }}@endif
                                        </span>
                                    </span>
                                    <span class="font-mono text-xs font-semibold">{{ $bonus->code }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-3 text-xs text-ink-500">Se aplica solo al pagar con tu sesión iniciada. Uno por pedido; no aplica al envío.</p>
                    </section>
                @endif
                <section class="card p-6">
                    <h2 class="font-display text-lg font-semibold">Mis datos</h2>
                    <form method="post" action="{{ route('store.account.update') }}" class="mt-4 space-y-4">
                        @csrf @method('put')
                        <div>
                            <label for="name" class="field-label">Nombre</label>
                            <input id="name" name="name" value="{{ old('name', $user->name) }}" class="field" required>
                            @error('name') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <p class="text-sm text-ink-600">{{ $user->email }} · {{ $user->phone }}</p>
                        <label class="flex gap-3 text-sm text-ink-600">
                            <input type="hidden" name="accepts_marketing" value="0">
                            <input type="checkbox" name="accepts_marketing" value="1" @checked($customer?->marketing_consent_at) class="mt-0.5 size-4 accent-volt-600">
                            Quiero recibir promociones y ofertas
                        </label>
                        <button type="submit" class="btn-dark w-full">Guardar</button>
                    </form>
                </section>

                <section class="card p-6">
                    <h2 class="font-display text-lg font-semibold">Cambiar contraseña</h2>
                    <form method="post" action="{{ route('store.account.password') }}" class="mt-4 space-y-4">
                        @csrf @method('put')
                        <input name="current_password" type="password" placeholder="Contraseña actual" autocomplete="current-password" class="field">
                        @error('current_password') <p class="-mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                        <input name="password" type="password" placeholder="Nueva contraseña" autocomplete="new-password" class="field">
                        @error('password') <p class="-mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                        <input name="password_confirmation" type="password" placeholder="Repite la nueva contraseña" autocomplete="new-password" class="field">
                        <button type="submit" class="btn-ghost w-full">Actualizar contraseña</button>
                    </form>
                </section>
            </div>
        </div>
    </div>
</x-layouts::store>
