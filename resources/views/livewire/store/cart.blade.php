@php
    $zones = $this->zones;
    $zone = $this->zone;
    $openOrder = $this->openOrder;
    $activeOrders = $this->activeOrders;
    $addsToOpen = $this->addsToOpenOrder;
    $shipping = $addsToOpen ? 0 : $this->shippingFee;
    $bonusDiscount = $addsToOpen ? 0 : $this->bonusDiscount;
    $total = $subtotal - $bonusDiscount + ($shipping ?? 0);
    $whatsappLink = $this->whatsappLink;
    $onCheckoutPage = request()->routeIs('store.checkout');
    $showForm = $editingDetails || ! $this->hasSavedDetails;
@endphp
{{--
    Pedido vivo (ADR-013): barra fija con el pedido en curso + panel que se abre desde abajo
    para confirmar deslizando. Reemplaza al carrito y al checkout de varios pasos.
--}}
<div x-data="{ open: false, bump: false, added: null }"
     x-on:cart-updated.window="
        if ($event.detail?.open) { open = true }
        else if ($event.detail?.added) { added = $event.detail.added; bump = true; setTimeout(() => bump = false, 1800) }"
     x-on:keydown.escape.window="open = false"
     x-effect="document.documentElement.classList.toggle('overflow-hidden', open)">

    {{-- Botón del encabezado --}}
    <button type="button" @click="open = true" class="relative hidden size-11 place-items-center rounded-full text-ink-800 transition hover:bg-ink-100 lg:grid" aria-label="Ver tu pedido ({{ $count }} productos)">
        <x-heroicon-o-bolt class="size-6"/>
        @if ($count > 0)
            <span class="brand-gradient absolute -top-0.5 -right-0.5 grid min-w-5 place-items-center rounded-full px-1 text-[11px] leading-5 font-bold">{{ $count }}</span>
        @endif
        @if ($activeOrders->isNotEmpty())
            {{-- Aviso: hay pedidos en curso (se ven al abrir el rayo). --}}
            <span class="absolute -bottom-0.5 -left-0.5 flex size-3.5" title="Tienes pedidos en curso">
                <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex size-3.5 rounded-full border-2 border-surface bg-emerald-500"></span>
            </span>
        @endif
    </button>

    <template x-teleport="body">
        <div x-on:open-order.window="open = true">
            @unless ($onCheckoutPage)
                <x-store.mobile-nav :count="$count" :active-orders="$activeOrders->count()"/>
            @endunless

            {{-- Barra fija del pedido vivo --}}
            @if ($count > 0 && ! $onCheckoutPage)
                <div x-show="! open" x-transition.opacity
                     class="keep-dark fixed inset-x-3 bottom-[calc(5.75rem+env(safe-area-inset-bottom))] z-40 sm:left-auto sm:right-5 sm:w-[26rem] lg:bottom-5">
                    <p x-show="bump" x-cloak x-transition
                       class="mb-2 flex items-center gap-2 rounded-xl bg-emerald-500 px-3 py-2 text-xs font-semibold text-white shadow-lg">
                        <x-heroicon-m-check-circle class="size-4 shrink-0"/> <span class="truncate" x-text="added + ' se sumó a tu pedido'"></span>
                    </p>
                    <button type="button" @click="open = true"
                            class="flex w-full items-center gap-3 rounded-2xl border border-white/10 bg-ink-950/95 p-2.5 pr-3 text-left text-white shadow-2xl shadow-volt-900/30 backdrop-blur-xl transition"
                            x-bind:class="bump && 'ring-2 ring-pulse-400'">
                        <span class="flex shrink-0 -space-x-3">
                            @foreach (array_slice($lines, 0, 3) as $line)
                                <span class="size-11 overflow-hidden rounded-xl border-2 border-ink-950 bg-white p-0.5" wire:key="bar-{{ $line->variant->id }}">
                                    <x-store.product-image :product="$line->variant->product" class="rounded-lg"/>
                                </span>
                            @endforeach
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-xs text-ink-300">
                                @if ($addsToOpen)
                                    Sumar a {{ $openOrder->code }}
                                @else
                                    Tu pedido · {{ $count }} {{ $count === 1 ? 'producto' : 'productos' }}
                                @endif
                            </span>
                            <span class="block truncate font-display text-[17px] font-semibold">{{ \App\Support\Money::format($total) }}
                                <span class="text-xs font-normal text-ink-300">
                                    @if ($addsToOpen) · sin otro envío
                                    @elseif ($zone) · {{ $shipping === 0 ? 'domicilio GRATIS' : 'con envío' }}{{ $zone->delivery_estimate ? ' · '.$zone->delivery_estimate : '' }}
                                    @endif
                                </span>
                            </span>
                        </span>
                        <span class="brand-gradient flex shrink-0 items-center gap-1 rounded-xl px-4 py-2.5 text-sm font-semibold">
                            Pedir <x-heroicon-m-arrow-up class="size-4"/>
                        </span>
                    </button>
                </div>
            @elseif ($whatsappLink && ! $onCheckoutPage)
                <a href="{{ \App\Support\WhatsApp::link(app(\App\Support\Storefront::class)->whatsappNumber(), 'Hola IComez, quiero hacer una consulta.') }}" target="_blank" rel="noopener" aria-label="Escríbenos por WhatsApp"
                   class="fixed right-5 bottom-5 z-30 hidden size-14 lg:grid place-items-center rounded-full bg-[#25D366] text-white shadow-lg shadow-emerald-900/20 transition hover:scale-105">
                    <x-store.whatsapp-icon class="size-7"/>
                </a>
            @endif

            {{-- Panel del pedido --}}
            <div x-cloak x-show="open" class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="Tu pedido">
                <div x-show="open" x-transition.opacity class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="open = false"></div>
                <section x-show="open" x-trap.inert.noscroll="open"
                         x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full sm:translate-y-8 sm:opacity-0" x-transition:enter-end="translate-y-0 sm:opacity-100"
                         x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full sm:translate-y-8 sm:opacity-0"
                         class="st-cart absolute inset-x-0 bottom-0 flex max-h-[92dvh] flex-col rounded-t-3xl bg-surface shadow-2xl sm:left-auto sm:right-5 sm:bottom-5 sm:w-[28rem] sm:rounded-3xl">
                    <div class="mx-auto mt-2.5 h-1.5 w-10 rounded-full bg-ink-200 sm:hidden" aria-hidden="true"></div>
                    <header class="flex items-center justify-between px-5 pt-3 pb-3 sm:pt-5">
                        <div>
                            <h2 class="font-display text-lg font-semibold">{{ $addsToOpen ? 'Sumar a tu pedido' : ($lines === [] && $activeOrders->isNotEmpty() ? 'Tus pedidos' : 'Tu pedido') }}</h2>
                            @if ($count > 0)
                                <p class="text-xs text-ink-500">{{ $count }} {{ $count === 1 ? 'producto' : 'productos' }} · confirmamos disponibilidad antes de cobrarte</p>
                            @endif
                        </div>
                        <button type="button" @click="open = false" class="rounded-full p-2 text-ink-500 hover:bg-ink-100" aria-label="Cerrar"><x-heroicon-o-x-mark class="size-5"/></button>
                    </header>

                    @if ($lines === [] && $activeOrders->isNotEmpty())
                        {{-- Sin productos nuevos: el rayo muestra los pedidos en curso, como en una app. --}}
                        <div class="flex-1 overflow-y-auto overscroll-contain px-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                            <x-store.active-orders :orders="$activeOrders"/>
                            <a href="{{ route('store.catalog') }}" class="btn-dark mt-5 w-full" wire:navigate @click="open = false">Seguir comprando</a>
                        </div>
                    @elseif ($lines === [])
                        <div class="flex flex-col items-center px-8 pt-6 pb-10 text-center">
                            <span class="grid size-16 place-items-center rounded-2xl bg-volt-50 text-volt-600"><x-heroicon-o-bolt class="size-8"/></span>
                            <p class="mt-4 font-display text-lg font-semibold">Tu pedido está vacío</p>
                            <p class="mt-1 text-sm text-ink-500">Toca «Lo quiero» en cualquier producto y pides en segundos.</p>
                            @if ($openOrder)
                                <a href="{{ $openOrder->trackingUrl() }}" class="mt-4 text-sm font-medium text-volt-600 underline" wire:navigate>Ver mi pedido {{ $openOrder->code }}</a>
                            @endif
                            <a href="{{ route('store.catalog') }}" class="btn-dark mt-6" wire:navigate @click="open = false">Explorar la tienda</a>
                        </div>
                    @else
                        <div class="flex-1 space-y-5 overflow-y-auto overscroll-contain px-5 pb-4">
                            @php($otherOrders = $addsToOpen ? $activeOrders->reject(fn ($order) => $order->is($openOrder)) : $activeOrders)
                            @if ($otherOrders->isNotEmpty())
                                <x-store.active-orders :orders="$otherOrders" compact/>
                            @endif
                            @if ($addsToOpen)
                                <div class="flex gap-3 rounded-2xl bg-pulse-50 p-3.5 text-sm text-ink-800">
                                    <x-heroicon-o-sparkles class="size-5 shrink-0 text-pulse-600"/>
                                    <p>Tu pedido <strong>{{ $openOrder->code }}</strong> aún está en confirmación: lo que agregues se suma ahí, <strong>sin otro envío</strong> y sin volver a escribir tus datos.
                                        <button type="button" wire:click="$set('separateOrder', true)" class="font-medium text-volt-600 underline">Prefiero un pedido aparte</button></p>
                                </div>
                            @endif

                            {{-- Productos --}}
                            <ul class="divide-y divide-ink-100 rounded-2xl border border-ink-100">
                                @foreach ($lines as $line)
                                    <li class="flex items-center gap-3 p-3" wire:key="line-{{ $line->variant->id }}">
                                        <span class="size-14 shrink-0 overflow-hidden rounded-xl border border-ink-100 bg-white p-1">
                                            <x-store.product-image :product="$line->variant->product" class="rounded-lg"/>
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <p class="line-clamp-2 text-sm leading-snug font-medium">{{ $line->variant->displayName() }}</p>
                                            @unless ($line->isSellable())
                                                <p class="text-xs font-medium text-rose-600">Se agotó: retíralo para continuar.</p>
                                            @else
                                                <p class="text-sm font-semibold">{{ \App\Support\Money::format($line->total()) }}</p>
                                            @endunless
                                        </div>
                                        <div class="flex items-center rounded-full border border-ink-200">
                                            <button type="button" wire:click="{{ $line->quantity > 1 ? 'decrement' : 'remove' }}({{ $line->variant->id }})" class="grid size-8 place-items-center text-ink-600" aria-label="{{ $line->quantity > 1 ? 'Quitar uno' : 'Quitar producto' }}">
                                                @if ($line->quantity > 1)<x-heroicon-m-minus class="size-3.5"/>@else<x-heroicon-o-trash class="size-3.5"/>@endif
                                            </button>
                                            <span class="w-6 text-center text-sm font-semibold tabular-nums">{{ $line->quantity }}</span>
                                            <button type="button" wire:click="increment({{ $line->variant->id }})" class="grid size-8 place-items-center text-ink-600" aria-label="Agregar uno"><x-heroicon-m-plus class="size-3.5"/></button>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            {{-- Pedido abierto: a dónde llega y cómo paga, con opción de cambiar el pago. --}}
                            @if ($addsToOpen)
                                <section class="space-y-3">
                                    <h3 class="text-xs font-semibold tracking-wide text-ink-500 uppercase">Tu pedido {{ $openOrder->code }}</h3>
                                    {{-- La dirección se puede corregir mientras el pedido siga en confirmación (la zona no, porque define el envío). --}}
                                    <div class="rounded-2xl border border-ink-100 p-3.5 text-sm">
                                        <div class="flex items-start gap-3">
                                            <x-heroicon-o-map-pin class="mt-0.5 size-5 shrink-0 text-volt-600"/>
                                            <div class="min-w-0 flex-1">
                                                <p class="font-medium">{{ $openOrder->customer_name }} · {{ $openOrder->customer_phone }}</p>
                                                @unless ($editingOpenAddress)
                                                    <p class="text-ink-500">{{ $openOrder->address }}{{ $openOrder->neighborhood ? ', '.$openOrder->neighborhood : '' }}{{ $openOrder->address_details ? ' · '.$openOrder->address_details : '' }} · {{ $openOrder->shipping_zone_name }}</p>
                                                    <p class="mt-0.5 text-xs text-ink-500">Envío ya incluido en tu pedido: lo que sumes no paga otro.</p>
                                                @else
                                                    <p class="text-xs text-ink-500">Zona: {{ $openOrder->shipping_zone_name }} · ¿Otra zona? Escríbenos por WhatsApp.</p>
                                                @endunless
                                            </div>
                                            @unless ($editingOpenAddress)
                                                <button type="button" wire:click="editOpenAddress" class="text-xs font-semibold text-volt-600">Cambiar</button>
                                            @endunless
                                        </div>
                                        @if ($editingOpenAddress)
                                            <div class="mt-3 grid grid-cols-2 gap-2.5">
                                                <div class="col-span-2">
                                                    <label for="open-address" class="sr-only">Dirección</label>
                                                    <input id="open-address" type="text" wire:model="openAddress" autocomplete="street-address" placeholder="Dirección · Calle 5 # 38-25" class="field">
                                                    @error('openAddress') <p data-field-error class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                                </div>
                                                <div>
                                                    <label for="open-neighborhood" class="sr-only">Barrio</label>
                                                    <input id="open-neighborhood" type="text" wire:model="openNeighborhood" placeholder="Barrio" class="field">
                                                </div>
                                                <div>
                                                    <label for="open-details" class="sr-only">Apto, torre o referencia</label>
                                                    <input id="open-details" type="text" wire:model="openAddressDetails" placeholder="Apto / referencia" class="field">
                                                </div>
                                                <div class="col-span-2 flex justify-end gap-2">
                                                    <button type="button" wire:click="cancelOpenAddress" class="btn-ghost px-4 py-2 text-sm">Cancelar</button>
                                                    <button type="button" wire:click="saveOpenAddress" wire:loading.attr="disabled" class="btn-primary px-4 py-2 text-sm">Guardar dirección</button>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    <div>
                                        <p class="mb-2 text-xs font-semibold tracking-wide text-ink-500 uppercase">¿Cómo pagas?</p>
                                        <x-store.payment-options :selected="app(\App\Support\PaymentOptions::class)->valueFor($openOrder->payment_method, $openOrder->payment_method_name)" action="changeOpenPayment"
                                            :cod-allowed="$openOrder->shippingZone?->allows_cash_on_delivery !== false"/>
                                    </div>
                                </section>
                            @endif

                            @if (! $addsToOpen)
                                @if ($zones->isEmpty())
                                    <div class="rounded-2xl bg-volt-50/70 p-4 text-sm text-volt-900">
                                        Estamos activando las entregas en línea. Termina tu pedido por WhatsApp y te atendemos de inmediato.
                                    </div>
                                @else
                                    {{-- Entrega --}}
                                    <section>
                                        <h3 class="text-xs font-semibold tracking-wide text-ink-500 uppercase">¿Dónde te lo entregamos?</h3>
                                        <div class="-mx-5 mt-2 flex gap-2 overflow-x-auto px-5 pb-1">
                                            @foreach ($zones as $item)
                                                @php($fee = $item->feeFor($subtotal))
                                                <button type="button" wire:click="$set('zoneId', {{ $item->id }})" wire:key="zone-{{ $item->id }}"
                                                        @class([
                                                            'shrink-0 rounded-xl border px-3.5 py-2 text-left transition',
                                                            'border-volt-500 bg-volt-50 ring-4 ring-volt-500/10' => $zoneId === $item->id,
                                                            'border-ink-200 hover:border-ink-400' => $zoneId !== $item->id,
                                                        ])>
                                                    <span class="block text-sm font-semibold">{{ $item->name }}</span>
                                                    <span class="block text-xs text-ink-500">{{ $fee === 0 ? 'Envío gratis' : \App\Support\Money::format($fee) }}{{ $item->delivery_estimate ? ' · '.$item->delivery_estimate : '' }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                        @error('zoneId') <p data-field-error class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                                    </section>

                                    {{-- Datos --}}
                                    <section>
                                        <h3 class="text-xs font-semibold tracking-wide text-ink-500 uppercase">Tus datos</h3>
                                        @if (! $showForm)
                                            <div class="mt-2 flex items-start gap-3 rounded-2xl border border-ink-100 p-3.5 text-sm">
                                                <x-heroicon-o-map-pin class="mt-0.5 size-5 shrink-0 text-volt-600"/>
                                                <div class="min-w-0 flex-1">
                                                    <p class="font-medium">{{ $name }} · {{ $phone }}</p>
                                                    <p class="truncate text-ink-500">{{ $address }}{{ $neighborhood ? ', '.$neighborhood : '' }}{{ $addressDetails ? ' · '.$addressDetails : '' }}</p>
                                                </div>
                                                <button type="button" wire:click="editDetails" class="text-xs font-semibold text-volt-600">Cambiar</button>
                                            </div>
                                            <x-store.delivery-location :location="$deliveryLocation" compact class="mt-2"/>
                                        @else
                                            <div class="mt-2 grid grid-cols-2 gap-2.5">
                                                <div class="col-span-2">
                                                    <label for="bar-name" class="sr-only">Nombre completo</label>
                                                    <input id="bar-name" type="text" wire:model.blur="name" autocomplete="name" placeholder="Nombre completo" class="field">
                                                    @error('name') <p data-field-error class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                                </div>
                                                <div class="col-span-2">
                                                    <label for="bar-phone" class="sr-only">Celular (WhatsApp)</label>
                                                    <input id="bar-phone" type="tel" inputmode="tel" wire:model.blur="phone" autocomplete="tel-national" placeholder="Celular (WhatsApp) · 300 123 4567" class="field">
                                                    @error('phone') <p data-field-error class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                                </div>
                                                <div class="col-span-2">
                                                    <label for="bar-address" class="sr-only">Dirección</label>
                                                    <input id="bar-address" type="text" wire:model.blur="address" autocomplete="street-address" placeholder="Dirección · Calle 5 # 38-25" class="field">
                                                    @error('address') <p data-field-error class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                                </div>
                                                <div>
                                                    <label for="bar-neighborhood" class="sr-only">Barrio</label>
                                                    <input id="bar-neighborhood" type="text" wire:model.blur="neighborhood" placeholder="Barrio" class="field">
                                                    @error('neighborhood') <p data-field-error class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                                </div>
                                                <div>
                                                    <label for="bar-details" class="sr-only">Apto, torre o referencia</label>
                                                    <input id="bar-details" type="text" wire:model.blur="addressDetails" placeholder="Apto / referencia" class="field">
                                                </div>
                                                <x-store.delivery-location :location="$deliveryLocation" compact class="col-span-2"/>
                                            </div>
                                        @endif
                                    </section>

                                    {{-- Pago --}}
                                    <section>
                                        <h3 class="text-xs font-semibold tracking-wide text-ink-500 uppercase">¿Cómo pagas? · cobramos solo cuando confirmemos</h3>
                                        <div class="mt-2">
                                            <x-store.payment-options :selected="$paymentMethod" action="choosePayment" :cod-allowed="! $zone || $zone->allows_cash_on_delivery"/>
                                        </div>
                                        @error('paymentMethod') <p data-field-error class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                                    </section>

                                    <div class="space-y-2 text-sm text-ink-600">
                                        <label class="flex cursor-pointer gap-2.5">
                                            <input type="checkbox" wire:model="acceptsPolicy" class="mt-0.5 size-4 shrink-0 accent-volt-600">
                                            <span>Autorizo el tratamiento de mis datos para este pedido (<a href="{{ route('store.privacy') }}" target="_blank" class="font-medium text-volt-600 underline">política</a>).</span>
                                        </label>
                                        @error('acceptsPolicy') <p data-field-error class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                        <label class="flex cursor-pointer gap-2.5">
                                            <input type="checkbox" wire:model="rememberMe" class="mt-0.5 size-4 shrink-0 accent-volt-600">
                                            <span>Recordar mis datos en este dispositivo para pedir en un toque.</span>
                                        </label>
                                    </div>
                                    <div class="hidden" aria-hidden="true"><label>No llenar <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label></div>
                                @endif
                            @endif
                        </div>

                        {{-- Total y confirmación --}}
                        <footer class="border-t border-ink-100 px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                            @unless ($addsToOpen)
                                <x-store.bonus-row :bonus="$this->bonus" :pending="$this->pendingBonus" :discount="$bonusDiscount" :subtotal="$subtotal" :logged-in="auth()->check()" class="mb-3"/>
                            @endunless
                            <div class="flex items-baseline justify-between">
                                <span class="text-sm text-ink-600">
                                    @if ($addsToOpen) Se suma a {{ $openOrder->code }}
                                    @elseif ($shipping === null) Elige la zona para sumar el envío
                                    @elseif ($shipping === 0) Total con <strong class="font-semibold text-emerald-700">domicilio GRATIS</strong>
                                    @else Total con envío {{ \App\Support\Money::format($shipping) }}
                                    @endif
                                </span>
                                <span class="font-display text-2xl font-semibold tracking-tight">{{ \App\Support\Money::format($total) }}</span>
                            </div>
                            @if (! $addsToOpen && $zone && $shipping !== null && ($missingForFree = \App\Support\StorePromo::missingForFreeShipping($zone, $subtotal)))
                                <p class="mt-1 text-xs font-medium text-emerald-700">Agrega {{ \App\Support\Money::format($missingForFree) }} más y el domicilio a {{ $zone->name }} es GRATIS.</p>
                            @endif

                            @error('order')
                                <p class="mt-3 rounded-xl bg-rose-50 px-3 py-2.5 text-sm text-rose-700">{{ $message }}</p>
                            @else
                                @if ($errors->any())
                                    <p class="mt-3 rounded-xl bg-rose-50 px-3 py-2.5 text-sm text-rose-700" role="alert">
                                        Te falta un dato: {{ $errors->first() }}
                                    </p>
                                @endif
                            @enderror

                            @if ($addsToOpen)
                                <x-store.swipe-confirm action="addToOpenOrder" label="Desliza para sumar al pedido" tap-label="o súmalo con un toque" class="mt-4"/>
                            @elseif ($zones->isNotEmpty())
                                <x-store.swipe-confirm action="placeOrder" label="Desliza para pedir" tap-label="o pide con un toque" class="mt-4"/>
                            @endif

                            @if ($whatsappLink)
                                <a href="{{ $whatsappLink }}" target="_blank" rel="noopener"
                                   @class(['mt-3 flex w-full items-center justify-center gap-2 rounded-full py-3 text-sm font-semibold transition', 'btn-whatsapp' => $zones->isEmpty() && ! $addsToOpen, 'border border-ink-200 text-ink-700 hover:border-[#25D366] hover:text-[#128C4B]' => $zones->isNotEmpty() || $addsToOpen])>
                                    <x-store.whatsapp-icon class="size-4"/> Terminar por WhatsApp
                                </a>
                            @endif
                        </footer>
                    @endif
                </section>
            </div>
        </div>
    </template>
</div>
