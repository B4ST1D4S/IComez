<div class="mx-auto max-w-6xl px-4 pt-8 sm:px-6 lg:px-8">
    @php($lines = $this->lines)
    @php($zones = $this->zones)
    @php($zone = $this->zone)

    <h1 class="font-display text-3xl font-semibold tracking-tight">Finalizar pedido</h1>
    <p class="mt-1 flex items-center gap-1.5 text-sm text-ink-500"><x-heroicon-m-lock-closed class="size-4"/> No pagas nada ahora: primero confirmamos disponibilidad y te escribimos.</p>

    @if ($lines === [])
        <div class="card mt-8 px-8 py-16 text-center">
            <x-heroicon-o-shopping-bag class="mx-auto size-10 text-ink-300"/>
            <p class="mt-4 font-display text-lg font-semibold">Tu carrito está vacío</p>
            <a href="{{ route('store.catalog') }}" class="btn-dark mt-6" wire:navigate>Ir a la tienda</a>
        </div>
    @elseif ($zones->isEmpty())
        <div class="card mt-8 px-8 py-14 text-center">
            <x-heroicon-o-map-pin class="mx-auto size-10 text-volt-500"/>
            <p class="mt-4 font-display text-lg font-semibold">Estamos configurando las zonas de entrega</p>
            <p class="mt-1 text-ink-500">Escríbenos por WhatsApp y tomamos tu pedido de inmediato.</p>
            @if ($wa = \App\Support\WhatsApp::link(app(\App\Support\Storefront::class)->whatsappNumber(), 'Hola IComez, quiero hacer un pedido.'))
                <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn-whatsapp mt-6"><x-store.whatsapp-icon class="size-5"/> Pedir por WhatsApp</a>
            @endif
        </div>
    @else
        <form wire:submit="placeOrder" class="mt-8 grid gap-8 lg:grid-cols-[1fr_24rem]" novalidate>
            <div class="space-y-6">
                {{-- 1. Contacto --}}
                <section class="card p-6 sm:p-8">
                    <h2 class="flex items-center gap-3 font-display text-lg font-semibold"><span class="brand-gradient grid size-7 place-items-center rounded-full text-sm">1</span> Tus datos</h2>
                    <div class="mt-6 grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="name" class="field-label">Nombre completo</label>
                            <input id="name" type="text" wire:model.blur="name" autocomplete="name" class="field" required>
                            @error('name') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="phone" class="field-label">Celular (WhatsApp)</label>
                            <input id="phone" type="tel" inputmode="tel" wire:model.blur="phone" autocomplete="tel-national" placeholder="300 123 4567" class="field" required>
                            @error('phone') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="email" class="field-label">Correo <span class="font-normal text-ink-400">(opcional)</span></label>
                            <input id="email" type="email" wire:model.blur="email" autocomplete="email" class="field">
                            @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </section>

                {{-- 2. Entrega --}}
                <section class="card p-6 sm:p-8">
                    <h2 class="flex items-center gap-3 font-display text-lg font-semibold"><span class="brand-gradient grid size-7 place-items-center rounded-full text-sm">2</span> Entrega</h2>
                    <fieldset class="mt-6">
                        <legend class="field-label">Municipio</legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($zones as $item)
                                <label wire:key="zone-{{ $item->id }}" @class([
                                    'flex cursor-pointer items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm transition',
                                    'border-volt-500 bg-volt-50/60 ring-4 ring-volt-500/10' => $zoneId === $item->id,
                                    'border-ink-200 bg-surface hover:border-ink-300' => $zoneId !== $item->id,
                                ])>
                                    <span class="flex items-center gap-3">
                                        <input type="radio" wire:model.live="zoneId" value="{{ $item->id }}" class="accent-volt-600">
                                        <span>
                                            <span class="block font-medium">{{ $item->name }}</span>
                                            @if ($item->delivery_estimate)<span class="block text-xs text-ink-500">{{ $item->delivery_estimate }}</span>@endif
                                        </span>
                                    </span>
                                    <span class="font-semibold whitespace-nowrap">{{ $item->feeFor($this->subtotal) === 0 ? 'Gratis' : \App\Support\Money::format($item->feeFor($this->subtotal)) }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('zoneId') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </fieldset>

                    <div class="mt-5 grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="address" class="field-label">Dirección</label>
                            <input id="address" type="text" wire:model.blur="address" autocomplete="street-address" placeholder="Calle 5 # 38-25" class="field" required>
                            @error('address') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <x-store.delivery-location :location="$deliveryLocation"/>
                        </div>
                        <div>
                            <label for="neighborhood" class="field-label">Barrio @if ($paymentMethod === 'cash_on_delivery')<span class="text-rose-500">*</span>@endif</label>
                            <input id="neighborhood" type="text" wire:model.blur="neighborhood" class="field">
                            @error('neighborhood') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="addressDetails" class="field-label">Apto, torre o referencia</label>
                            <input id="addressDetails" type="text" wire:model.blur="addressDetails" placeholder="Apto 502, torre B" class="field">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="notes" class="field-label">Notas para la entrega <span class="font-normal text-ink-400">(opcional)</span></label>
                            <textarea id="notes" wire:model.blur="notes" rows="2" class="field" placeholder="Horario, portería, etc."></textarea>
                        </div>
                    </div>
                </section>

                {{-- 3. Pago --}}
                <section class="card p-6 sm:p-8">
                    <h2 class="flex items-center gap-3 font-display text-lg font-semibold"><span class="brand-gradient grid size-7 place-items-center rounded-full text-sm">3</span> ¿Cómo quieres pagar?</h2>
                    <div class="mt-6 grid gap-3">
                        @foreach (app(\App\Support\PaymentOptions::class)->choices() as $choice)
                            @php($method = $choice['method'])
                            @php($disabled = $method === \App\Enums\PaymentMethod::CashOnDelivery && $zone && ! $zone->allows_cash_on_delivery)
                            <label @class([
                                'flex gap-4 rounded-xl border px-4 py-4 transition',
                                'cursor-not-allowed opacity-50' => $disabled,
                                'cursor-pointer' => ! $disabled,
                                'border-volt-500 bg-volt-50/60 ring-4 ring-volt-500/10' => $paymentMethod === $choice['value'],
                                'border-ink-200 bg-surface hover:border-ink-300' => $paymentMethod !== $choice['value'],
                            ])>
                                <input type="radio" wire:model.live="paymentMethod" value="{{ $choice['value'] }}" class="mt-1 accent-volt-600" @disabled($disabled)>
                                <span>
                                    <span class="block text-sm font-semibold">{{ $choice['label'] }}</span>
                                    <span class="block text-sm text-ink-500">{{ $disabled ? 'No disponible en '.$zone->name.'.' : $choice['description'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('paymentMethod') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </section>
            </div>

            {{-- Resumen --}}
            <aside class="lg:sticky lg:top-28 lg:self-start">
                <div class="card p-6">
                    <h2 class="font-display text-lg font-semibold">Resumen</h2>
                    <ul class="mt-4 divide-y divide-ink-100">
                        @foreach ($lines as $line)
                            <li class="flex gap-3 py-3" wire:key="sum-{{ $line->variant->id }}">
                                <div class="relative size-14 shrink-0 overflow-hidden rounded-lg border border-ink-100 bg-surface p-1">
                                    <x-store.product-image :product="$line->variant->product" class="rounded-md"/>
                                    <span class="absolute -top-1.5 -right-1.5 grid size-5 place-items-center rounded-full bg-ink-900 text-[11px] font-bold text-ink-50">{{ $line->quantity }}</span>
                                </div>
                                <div class="min-w-0 flex-1 text-sm">
                                    <p class="line-clamp-2 font-medium">{{ $line->variant->displayName() }}</p>
                                    @unless ($line->isSellable())<p class="text-xs text-rose-600">Agotado</p>@endunless
                                </div>
                                <p class="text-sm font-semibold whitespace-nowrap">{{ \App\Support\Money::format($line->total()) }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <dl class="mt-4 space-y-2 border-t border-ink-100 pt-4 text-sm">
                        <div class="flex justify-between"><dt class="text-ink-600">Subtotal</dt><dd class="font-medium">{{ \App\Support\Money::format($this->subtotal) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-600">Envío</dt><dd class="font-medium">{{ $this->shippingFee === null ? 'Elige tu municipio' : ($this->shippingFee === 0 ? 'Gratis' : \App\Support\Money::format($this->shippingFee)) }}</dd></div>
                        @if ($this->bonusDiscount > 0)
                            <div class="flex justify-between text-emerald-700"><dt>Bono {{ $this->bonus->code }}</dt><dd class="font-semibold">−{{ \App\Support\Money::format($this->bonusDiscount) }}</dd></div>
                        @endif
                        <div class="flex items-baseline justify-between border-t border-ink-100 pt-3"><dt class="font-semibold">Total</dt><dd class="font-display text-2xl font-semibold">{{ \App\Support\Money::format($this->subtotal - $this->bonusDiscount + ($this->shippingFee ?? 0)) }}</dd></div>
                    </dl>
                    <x-store.bonus-row :bonus="$this->bonus" :pending="$this->pendingBonus" :discount="$this->bonusDiscount" :subtotal="$this->subtotal" :logged-in="auth()->check()" class="mt-3"/>
                    <p class="mt-1 text-xs text-ink-500">IVA incluido.</p>

                    <label class="mt-5 flex cursor-pointer gap-3 text-sm text-ink-600">
                        <input type="checkbox" wire:model="acceptsPolicy" class="mt-0.5 size-4 shrink-0 accent-volt-600">
                        <span>Autorizo a IComez a tratar mis datos para gestionar este pedido, según la <a href="{{ route('store.privacy') }}" target="_blank" class="font-medium text-volt-600 underline">política de tratamiento de datos</a>.</span>
                    </label>
                    @error('acceptsPolicy') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror

                    <div class="hidden" aria-hidden="true">
                        <label>No llenar <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label>
                    </div>

                    @error('order')
                        <div class="mt-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $message }}</div>
                    @enderror

                    <button type="submit" class="btn-primary mt-5 w-full py-4 text-base" wire:loading.attr="disabled" wire:target="placeOrder">
                        <span wire:loading.remove wire:target="placeOrder">Hacer pedido</span>
                        <span wire:loading wire:target="placeOrder">Enviando…</span>
                    </button>
                    <p class="mt-3 text-center text-xs text-ink-500">Te confirmamos por WhatsApp en minutos, en horario de atención.</p>
                </div>
            </aside>
        </form>
    @endif
</div>
