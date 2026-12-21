@use('App\Enums\DeliveryStatus')
@use('App\Enums\PaymentMethod')
@use('App\Support\Money')
{{-- Se actualiza sola cada 10 s y al volver a la pantalla: el mensajero ve al instante si la tienda registró el pago, una entrega nueva o un cambio. --}}
<div wire:poll.10s x-data x-on:visibilitychange.document="document.hidden || $wire.$refresh()">
    <div class="flex items-end justify-between gap-3">
        <div>
            <p class="text-sm font-medium text-volt-600">Hola, {{ \Illuminate\Support\Str::of($courier->name)->before(' ') }}</p>
            <h1 class="mt-0.5 font-display text-2xl font-semibold tracking-tight">Mis entregas</h1>
        </div>
        <button type="button" wire:click="$refresh" class="flex items-center gap-1.5 rounded-full border border-ink-200 px-3 py-2 text-xs font-medium text-ink-600">
            <x-heroicon-m-arrow-path class="size-4" wire:loading.class="animate-spin"/> Actualizar
        </button>
    </div>

    @if (session('courier_done'))
        <p class="mt-4 flex items-center gap-2 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800"><x-heroicon-o-check-circle class="size-5"/> {{ session('courier_done') }}</p>
    @endif
    @if ($completingId === null)
        @error('delivery')
            <p class="mt-4 rounded-2xl bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">{{ $message }}</p>
        @enderror
    @endif

    @forelse ($this->active as $delivery)
        @php
            $order = $delivery->order;
            $balance = $order->balanceToCollect();
            $isCod = $order->payment_method === PaymentMethod::CashOnDelivery;
            $unpaid = $balance > 0 && ! $isCod;
            // Entregar sin pago solo con autorización registrada por la tienda (se valida también en el servidor).
            $unpaidAuthorized = $unpaid && $delivery->unpaid_authorized_at !== null;
            // Pago registrado pero sin aprobar: ni pagado ni para cobrar; se espera la aprobación.
            $awaiting = $order->awaitingPaymentApproval();
            $inReview = $order->payments->contains(fn ($payment) => $payment->status === \App\Enums\PaymentRecordStatus::PendingReview);
            $destination = $delivery->hasDestination()
                ? $delivery->destination_lat.','.$delivery->destination_lng
                : ($order->hasDeliveryLocation() ? $order->delivery_lat.','.$order->delivery_lng : null)
                ?? $order->address.', '.($order->neighborhood ? $order->neighborhood.', ' : '').$order->shipping_zone_name.', Colombia';
            $mapsUrl = 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($destination);
            $onRoute = $delivery->status === DeliveryStatus::OnRoute;
        @endphp
        <article class="card mt-5 overflow-hidden" wire:key="delivery-{{ $delivery->id }}">
            <header class="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-3">
                <div class="min-w-0">
                    <p class="font-display text-lg leading-tight font-semibold">{{ $order->code }}</p>
                    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs font-medium text-ink-600">
                        <span class="inline-flex items-center gap-1"><x-heroicon-m-map-pin class="size-3.5 text-volt-600"/>{{ $order->shipping_zone_name }}</span>
                        <span aria-hidden="true">·</span>
                        <span>{{ $order->items->sum('quantity') }} {{ $order->items->sum('quantity') === 1 ? 'producto' : 'productos' }}</span>
                        <span aria-hidden="true">·</span>
                        <span>Total {{ Money::format($order->total) }}</span>
                    </p>
                </div>
                <span @class([
                    'chip',
                    'bg-ink-100 text-ink-700' => $delivery->status === DeliveryStatus::Assigned,
                    'bg-volt-50 text-volt-700' => $onRoute,
                    'bg-rose-50 text-rose-700' => $delivery->status === DeliveryStatus::Issue,
                ])>{{ $delivery->status->getLabel() }}</span>
            </header>

            <div class="space-y-4 p-4">
                {{-- Cliente y dirección --}}
                <div>
                    <p class="font-semibold">{{ $order->customer_name }}</p>
                    <p class="mt-0.5 text-sm text-ink-700">{{ $order->address }}@if ($order->address_details), {{ $order->address_details }}@endif</p>
                    @if ($order->neighborhood)<p class="text-sm text-ink-500">Barrio {{ $order->neighborhood }}</p>@endif
                    @if ($order->customer_notes)<p class="mt-2 rounded-xl bg-ink-50 px-3 py-2 text-sm text-ink-700">«{{ $order->customer_notes }}»</p>@endif
                    @if ($delivery->hasDestination())
                        <p class="mt-2 flex items-center gap-1.5 text-xs font-medium text-emerald-700"><x-heroicon-m-map-pin class="size-4"/> El cliente compartió su ubicación exacta</p>
                    @endif
                </div>

                <div class="grid grid-cols-3 gap-2 text-xs font-semibold">
                    <a href="tel:+{{ $order->customer_phone }}" class="flex flex-col items-center gap-1 rounded-xl border border-ink-200 py-2.5"><x-heroicon-o-phone class="size-5 text-volt-600"/> Llamar</a>
                    <a href="https://wa.me/{{ $order->customer_phone }}" target="_blank" rel="noopener" class="flex flex-col items-center gap-1 rounded-xl border border-ink-200 py-2.5"><x-store.whatsapp-icon class="size-5 text-[#25D366]"/> WhatsApp</a>
                    <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="flex flex-col items-center gap-1 rounded-xl border border-ink-200 py-2.5"><x-heroicon-o-map class="size-5 text-volt-600"/> Cómo llegar</a>
                </div>

                {{-- Paquete --}}
                <ul class="space-y-1 rounded-xl bg-ink-50 px-3 py-2.5 text-sm">
                    @foreach ($order->items as $item)
                        <li class="flex items-center justify-between gap-2">
                            <span class="flex min-w-0 items-center gap-2.5">
                                <x-product-thumb :product="$item->product" :alt="$item->displayName()" :size="40"/>
                                <span><span class="font-semibold">{{ $item->quantity }} ×</span> {{ $item->displayName() }}</span>
                            </span>
                            @if ($supplierCode = $item->supplierShortCode())
                                {{-- Proveedor (abreviatura) para saber dónde recoger el producto. --}}
                                <span class="shrink-0 rounded-md bg-ink-200/70 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-ink-700">{{ $supplierCode }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                {{-- Pago: siempre visible para que el mensajero sepa si cobra o no (ADR-018). --}}
                @if ($awaiting)
                    <div class="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="status">
                        <x-heroicon-o-clock class="mt-0.5 size-5 shrink-0"/>
                        <span>
                            <strong class="block">Pago por aprobar · no cobres nada</strong>
                            La tienda tiene el pago registrado y lo está aprobando. Espera: esta pantalla se actualiza sola.
                        </span>
                    </div>
                @elseif ($balance <= 0)
                    <p class="flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2.5 text-sm font-semibold text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                        <x-heroicon-o-check-circle class="size-5 shrink-0"/> Pagado · no cobres nada
                    </p>
                @elseif ($isCod)
                    <p class="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm font-semibold text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <x-heroicon-o-banknotes class="size-5 shrink-0"/>
                        <span>Contra entrega · cobra {{ Money::format($balance) }} al entregar<span class="block text-xs font-normal">En efectivo, transferencia o Nequi. Al entregar registras cómo te pagó.</span></span>
                    </p>
                @else
                    <div class="flex items-start gap-2 rounded-xl bg-rose-50 px-3 py-2.5 text-sm text-rose-800 dark:bg-rose-950/40 dark:text-rose-200" role="alert">
                        <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0"/>
                        <span>
                            <strong class="block">Pago pendiente · {{ Money::format($balance) }}</strong>
                            {{ $inReview ? 'El cliente envió un comprobante y lo estamos verificando.' : 'Paga por '.$order->paymentMethodLabel().' y aún no lo ha hecho.' }}
                            Antes de entregar, confirma con la tienda.
                        </span>
                    </div>
                @endif

                @if ($delivery->status === DeliveryStatus::Issue && $delivery->issue_note)
                    <p class="rounded-xl bg-rose-50 px-3 py-2.5 text-sm text-rose-800">Novedad: {{ $delivery->issue_note }}</p>
                @endif

                {{-- En ruta: progreso y ubicación --}}
                @if ($onRoute)
                    @php $progress = $delivery->currentProgress(); @endphp
                    <div x-data="courierTracker({ id: {{ $delivery->id }}, shares: @js($delivery->location_consent_at !== null), every: {{ $pingSeconds }}, progress: {{ $progress }} })"
                         class="rounded-2xl border border-volt-200 bg-volt-50/60 p-3.5">
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-semibold">Recorrido</span>
                            <span class="font-display font-semibold" x-text="progress + '%'">{{ $progress }}%</span>
                        </div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-ink-200"><div class="progress-gradient h-full rounded-full transition-all duration-700" x-bind:style="`width: ${progress}%`" style="width: {{ $progress }}%"></div></div>
                        <p class="mt-2 flex items-center gap-1.5 text-xs text-ink-600">
                            <template x-if="shares && ! error"><span class="flex items-center gap-1.5"><span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60"></span><span class="relative inline-flex size-2 rounded-full bg-emerald-500"></span></span> Compartiendo tu ubicación con el cliente. Deja esta pantalla abierta.</span></template>
                            <template x-if="shares && error"><span class="text-rose-600" x-text="error"></span></template>
                            <template x-if="! shares"><span>Sin ubicación: el avance se calcula por tiempo (≈ {{ $delivery->estimated_minutes }} min).</span></template>
                        </p>
                    </div>
                @endif

                {{-- Acciones --}}
                @if ($completingId === $delivery->id)
                    <form x-data="signaturePad()" x-on:submit.prevent="submit()" class="space-y-3 rounded-2xl border border-ink-200 p-3.5">
                        <h3 class="font-display font-semibold">Prueba de entrega</h3>
                        <label class="block">
                            <span class="field-label">Quién recibe</span>
                            <input type="text" wire:model="recipientName" class="field" autocomplete="off">
                            @error('recipientName') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
                        </label>
                        {{-- Pago (ADR-018): si la tienda no lo registró, el mensajero dice cómo pagó el cliente. --}}
                        @if ($awaiting)
                            <div class="flex items-start gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="status">
                        <x-heroicon-o-clock class="mt-0.5 size-5 shrink-0"/>
                        <span>
                            <strong class="block">Pago por aprobar · no cobres nada</strong>
                            La tienda tiene el pago registrado y lo está aprobando. Para confirmar la entrega espera la aprobación: esta pantalla se actualiza sola.
                        </span>
                    </div>
                        @elseif ($balance <= 0)
                            <p class="flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2.5 text-sm font-semibold text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                                <x-heroicon-o-check-circle class="size-5 shrink-0"/> Pago aprobado por la tienda · no cobres nada
                            </p>
                        @else
                            <div @class([
                                'space-y-3 rounded-xl border p-3 text-sm',
                                'border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100' => $isCod,
                                'border-rose-300 bg-rose-50 text-rose-950 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-100' => ! $isCod,
                            ]) role="alert">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="flex items-start gap-2 font-semibold">
                                        <x-heroicon-m-banknotes class="mt-0.5 size-5 shrink-0"/>
                                        {{ $isCod ? 'Contra entrega: cobra '.Money::format($balance) : 'La tienda no ha registrado el pago ('.Money::format($balance).')' }}
                                    </p>
                                    <button type="button" wire:click="$refresh" class="shrink-0 text-xs font-medium underline">
                                        <span wire:loading.remove wire:target="$refresh">Verificar</span><span wire:loading wire:target="$refresh">…</span>
                                    </button>
                                </div>
                                <p class="text-xs opacity-80">¿Cómo te pagó el cliente?</p>
                                <div class="grid gap-2 {{ $unpaidAuthorized ? 'grid-cols-3' : 'grid-cols-2' }}">
                                    @foreach (array_filter(['cash' => 'Efectivo', 'bank_transfer' => 'Transferencia o Nequi', 'unpaid' => $unpaidAuthorized ? 'No pagó (autorizado)' : null]) as $choice => $label)
                                        <button type="button" wire:click="$set('paymentChoice', @js($choice))" @class([
                                            'rounded-xl border px-2 py-2 text-xs font-semibold',
                                            'border-volt-500 bg-white text-volt-800 ring-2 ring-volt-500/30 dark:bg-ink-900 dark:text-volt-200' => $paymentChoice === $choice,
                                            'border-ink-200 bg-white/70 text-ink-700 dark:bg-ink-900/60 dark:text-ink-200' => $paymentChoice !== $choice,
                                        ])>{{ $label }}</button>
                                    @endforeach
                                </div>

                                @if (in_array($paymentChoice, ['cash', 'bank_transfer'], true))
                                    <label class="block">
                                        <span class="field-label">{{ $paymentChoice === 'cash' ? 'Efectivo que recibiste' : 'Valor de la transferencia' }}</span>
                                        <input type="text" inputmode="numeric" wire:model="collectedAmount" class="field" placeholder="0">
                                        <span class="mt-1 block text-xs opacity-80">
                                            Debe pagar {{ Money::format($balance) }}.
                                            {{ $paymentChoice === 'cash' ? 'El efectivo queda a tu nombre como «por entregar a la tienda» hasta que lo recibamos.' : 'Queda «por verificar» a tu nombre hasta que la tienda lo confirme.' }}
                                        </span>
                                    </label>
                                @endif

                                @if ($paymentChoice === 'bank_transfer')
                                    <div>
                                        <span class="field-label">Foto del comprobante</span>
                                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed border-ink-300 bg-white p-3 dark:bg-ink-900">
                                            @if ($paymentProof && method_exists($paymentProof, 'isPreviewable') && $paymentProof->isPreviewable())
                                                <img src="{{ $paymentProof->temporaryUrl() }}" alt="" class="size-14 rounded-lg object-cover">
                                                <span class="text-ink-600">Comprobante listo · tocar para cambiarlo</span>
                                            @elseif ($paymentProof)
                                                <span class="grid size-14 place-items-center rounded-lg bg-ink-100 text-ink-500"><x-heroicon-o-document-text class="size-6"/></span>
                                                <span class="text-ink-600">PDF listo · tocar para cambiarlo</span>
                                            @else
                                                <span class="grid size-14 place-items-center rounded-lg bg-ink-100 text-ink-500"><x-heroicon-o-camera class="size-6"/></span>
                                                <span class="text-ink-600" wire:loading.remove wire:target="paymentProof">Tomar foto del comprobante en el celular del cliente</span>
                                                <span class="text-ink-600" wire:loading wire:target="paymentProof">Subiendo…</span>
                                            @endif
                                            <input type="file" wire:model="paymentProof" accept="image/*,application/pdf" capture="environment" class="sr-only">
                                        </label>
                                        @error('paymentProof') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
                                    </div>
                                @endif

                                @if ($paymentChoice === 'unpaid')
                                    <p class="rounded-lg bg-white/70 px-3 py-2 text-xs dark:bg-ink-900/60">
                                        La tienda autorizó entregar sin pago{{ $delivery->unpaid_authorization_note ? ': '.$delivery->unpaid_authorization_note : '' }}. Queda registrado como <strong>entregado sin pago</strong>.
                                    </p>
                                @elseif ($unpaid && ! $unpaidAuthorized)
                                    <p class="rounded-lg bg-white/70 px-3 py-2 text-xs dark:bg-ink-900/60">
                                        <strong>Sin pago no se entrega.</strong> Si el cliente no puede pagar, no entregues y pide a la tienda que lo autorice; luego toca «Verificar».
                                    </p>
                                @endif
                            </div>
                        @endif
                        <div>
                            <span class="field-label">Foto de la entrega</span>
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed border-ink-300 p-3">
                                @if ($photo && method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                                    <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-16 rounded-lg object-cover">
                                    <span class="text-sm text-ink-600">Foto lista · tocar para cambiarla</span>
                                @else
                                    <span class="grid size-16 place-items-center rounded-lg bg-ink-100 text-ink-500"><x-heroicon-o-camera class="size-7"/></span>
                                    <span class="text-sm text-ink-600" wire:loading.remove wire:target="photo">Tomar foto del paquete entregado</span>
                                    <span class="text-sm text-ink-600" wire:loading wire:target="photo">Subiendo foto…</span>
                                @endif
                                <input type="file" wire:model="photo" accept="image/*" capture="environment" class="sr-only">
                            </label>
                            @error('photo') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <span class="field-label">Firma de quien recibe</span>
                                <button type="button" class="text-xs font-medium text-volt-600" x-on:click="clear()">Borrar firma</button>
                            </div>
                            <canvas x-ref="pad" class="h-40 w-full touch-none rounded-xl border border-ink-200 bg-white" wire:ignore
                                    x-on:pointerdown="down($event)" x-on:pointermove="move($event)" x-on:pointerup="up()" x-on:pointerleave="up()"></canvas>
                            <p class="mt-1 text-xs text-rose-600" x-show="missing" x-cloak>Falta la firma.</p>
                        </div>
                        @error('delivery')
                            <p class="rounded-xl bg-rose-50 px-3 py-2.5 text-sm font-medium text-rose-700" role="alert">{{ $message }}</p>
                        @enderror
                        <div class="flex gap-2">
                            <button type="button" wire:click="cancelForms" class="btn-ghost flex-1">Cancelar</button>
                            <button type="submit" class="btn-primary flex-[2]" wire:loading.attr="disabled" wire:target="complete,photo">
                                <x-heroicon-m-check class="size-5"/> Confirmar entrega
                            </button>
                        </div>
                    </form>
                @elseif ($reportingId === $delivery->id)
                    <form wire:submit="reportIssue" class="space-y-3 rounded-2xl border border-rose-200 p-3.5">
                        <h3 class="font-display font-semibold">Reportar novedad</h3>
                        <div class="flex flex-wrap gap-2 text-xs">
                            @foreach (['El cliente no está', 'No contesta el celular', 'Dirección incorrecta', 'Cliente rechazó el pedido'] as $reason)
                                <button type="button" wire:click="$set('issueNote', @js($reason))" class="rounded-full border border-ink-200 px-3 py-1.5">{{ $reason }}</button>
                            @endforeach
                        </div>
                        <textarea wire:model="issueNote" rows="2" class="field" placeholder="Cuéntanos qué pasó"></textarea>
                        <div class="flex gap-2">
                            <button type="button" wire:click="cancelForms" class="btn-ghost flex-1">Cancelar</button>
                            <button type="submit" class="btn flex-[2] bg-rose-600 text-white">Reportar</button>
                        </div>
                    </form>
                @elseif ($onRoute)
                    <div class="flex gap-2">
                        <button type="button" wire:click="openIssue({{ $delivery->id }})" class="btn-ghost flex-1">Novedad</button>
                        <button type="button" wire:click="openProof({{ $delivery->id }})" class="btn-primary flex-[2]"><x-heroicon-m-check-badge class="size-5"/> Entregar</button>
                    </div>
                @else
                    {{-- Salir a entregar: tiempo estimado y autorización de ubicación --}}
                    <div x-data="{ minutes: {{ $delivery->estimated_minutes ?? 30 }}, shares: false, busy: false,
                            go() {
                                this.busy = true;
                                const send = (point) => $wire.start({{ $delivery->id }}, this.minutes, this.shares, point).finally(() => this.busy = false);
                                if (! this.shares || ! navigator.geolocation) { send(null); return; }
                                navigator.geolocation.getCurrentPosition(
                                    (p) => send({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy }),
                                    () => send(null),
                                    { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 },
                                );
                            } }" class="space-y-3 rounded-2xl bg-ink-50 p-3.5">
                        <p class="text-sm font-semibold">¿Cuánto tardas en llegar?</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($routeMinutes as $option)
                                <button type="button" x-on:click="minutes = {{ $option }}" class="rounded-full border px-3 py-1.5 text-sm font-medium"
                                        x-bind:class="minutes === {{ $option }} ? 'border-volt-500 bg-volt-50 text-volt-800' : 'border-ink-200 bg-surface'">{{ $option < 60 ? $option.' min' : ($option / 60).' h' }}</button>
                            @endforeach
                        </div>
                        <label class="flex items-start gap-2.5 text-sm text-ink-700">
                            <input type="checkbox" x-model="shares" class="mt-0.5 size-5 rounded border-ink-300 text-volt-600">
                            <span>Autorizo compartir mi ubicación <strong>solo durante esta entrega</strong> para mostrarle al cliente el avance. Se borra a los {{ config('icomez.delivery_positions_days') }} días (<a href="{{ route('store.privacy') }}" class="underline" target="_blank">política</a>).</span>
                        </label>
                        <button type="button" x-on:click="go()" x-bind:disabled="busy" class="btn-primary w-full py-3.5 text-base">
                            <x-heroicon-m-truck class="size-5"/>
                            <span x-text="busy ? 'Saliendo…' : @js($delivery->status === DeliveryStatus::Issue ? 'Retomar la ruta' : 'Salir a entregar')"></span>
                        </button>
                    </div>
                @endif
            </div>
        </article>
    @empty
        <div class="card mt-6 flex flex-col items-center px-6 py-12 text-center">
            <span class="grid size-16 place-items-center rounded-2xl bg-volt-50 text-volt-600"><x-heroicon-o-truck class="size-8"/></span>
            <p class="mt-4 font-display text-lg font-semibold">No tienes entregas pendientes</p>
            <p class="mt-1 text-sm text-ink-500">Cuando te asignen un pedido aparecerá aquí.</p>
        </div>
    @endforelse

    @if ($this->deliveredToday->isNotEmpty())
        @php
            // Lo que el mensajero cobró hoy y debe entregar a la tienda.
            $collectedToday = $this->deliveredToday->flatMap(fn ($done) => $done->order->payments->where('source', 'courier')->where('recorded_by', $courier->id));
            $cashToday = (int) $collectedToday->filter(fn ($payment) => in_array($payment->method, [PaymentMethod::Cash, PaymentMethod::CashOnDelivery], true))->sum('amount');
            $transfersToday = (int) $collectedToday->where('method', PaymentMethod::BankTransfer)->sum('amount');
        @endphp
        <div class="mt-10 flex flex-wrap items-end justify-between gap-2">
            <h2 class="text-sm font-semibold tracking-wide text-ink-500 uppercase">Entregadas hoy · {{ $this->deliveredToday->count() }}</h2>
            @if ($cashToday > 0 || $transfersToday > 0)
                <p class="text-xs text-ink-600">
                    @if ($cashToday > 0)<span class="font-semibold text-ink-900">Efectivo por entregar: {{ Money::format($cashToday) }}</span>@endif
                    @if ($transfersToday > 0)<span class="ml-2">Transferencias: {{ Money::format($transfersToday) }}</span>@endif
                </p>
            @endif
        </div>
        <ul class="card mt-3 divide-y divide-ink-100">
            @foreach ($this->deliveredToday as $delivery)
                @php
                    $doneOrder = $delivery->order;
                    $mine = $doneOrder->payments->where('source', 'courier')->where('recorded_by', $courier->id)->first();
                    [$payLabel, $payClass] = match (true) {
                        $mine !== null => ['Cobraste '.Money::format($mine->amount).' · '.$mine->method->getLabel().' · '.$mine->status->getLabel(), $mine->status === \App\Enums\PaymentRecordStatus::Approved ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900'],
                        $doneOrder->balanceDue() <= 0 => ['Pagado', 'bg-emerald-50 text-emerald-800'],
                        $doneOrder->awaitingPaymentApproval() => ['Pago por aprobar', 'bg-amber-50 text-amber-900'],
                        default => ['Entregado sin pago', 'bg-rose-50 text-rose-700'],
                    };
                @endphp
                <li class="px-4 py-3 text-sm" wire:key="done-{{ $delivery->id }}">
                    <div class="flex items-center justify-between gap-3">
                        <span class="min-w-0 truncate"><span class="font-semibold">{{ $doneOrder->code }}</span> · {{ $doneOrder->customer_name }}</span>
                        <span class="shrink-0 text-ink-500">{{ $delivery->delivered_at?->timezone('America/Bogota')->format('g:i a') }}</span>
                    </div>
                    <p class="mt-0.5 truncate text-xs text-ink-500">
                        Recibió {{ $delivery->recipient_name }} · {{ $doneOrder->shipping_zone_name }} · {{ $doneOrder->items->sum('quantity') }} {{ $doneOrder->items->sum('quantity') === 1 ? 'producto' : 'productos' }} · {{ Money::format($doneOrder->total) }}
                    </p>
                    <span class="mt-1.5 inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $payClass }}">{{ $payLabel }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    @script
    <script>
        /** Envía la posición del mensajero cada `every` segundos mientras está en ruta (ADR-014). */
        Alpine.data('courierTracker', ({ id, shares, every, progress }) => ({
            shares, progress, error: null, watch: null, timer: null, last: null, lock: null,
            init() {
                if (! this.shares) return;
                if (! navigator.geolocation) { this.error = 'Tu celular no permite compartir la ubicación.'; return; }
                this.watch = navigator.geolocation.watchPosition(
                    (p) => { this.error = null; this.last = { lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy } },
                    () => { this.error = 'Activa la ubicación (GPS) y permite el acceso para compartir el avance.' },
                    { enableHighAccuracy: true, maximumAge: 10000, timeout: 30000 },
                );
                this.timer = setInterval(() => this.send(), every * 1000);
                setTimeout(() => this.send(), 3000);
                this.keepAwake();
                document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && this.keepAwake());
            },
            async send() {
                if (! this.last) return;
                this.progress = await $wire.ping(id, this.last);
            },
            async keepAwake() {
                try { this.lock = await navigator.wakeLock?.request('screen') } catch (e) {}
            },
            destroy() {
                this.watch !== null && navigator.geolocation.clearWatch(this.watch);
                clearInterval(this.timer);
                this.lock?.release?.();
            },
        }));

        /** Firma con el dedo en un lienzo; se envía como PNG junto con la foto. */
        Alpine.data('signaturePad', () => ({
            drawing: false, strokes: 0, missing: false, ctx: null,
            init() {
                const canvas = this.$refs.pad;
                const ratio = window.devicePixelRatio || 1;
                canvas.width = canvas.offsetWidth * ratio;
                canvas.height = canvas.offsetHeight * ratio;
                this.ctx = canvas.getContext('2d');
                this.ctx.scale(ratio, ratio);
                this.ctx.lineWidth = 2.5; this.ctx.lineCap = 'round'; this.ctx.lineJoin = 'round'; this.ctx.strokeStyle = '#0c1122';
            },
            point(event) { const r = this.$refs.pad.getBoundingClientRect(); return [event.clientX - r.left, event.clientY - r.top] },
            down(event) { this.drawing = true; this.$refs.pad.setPointerCapture?.(event.pointerId); const [x, y] = this.point(event); this.ctx.beginPath(); this.ctx.moveTo(x, y) },
            move(event) { if (! this.drawing) return; const [x, y] = this.point(event); this.ctx.lineTo(x, y); this.ctx.stroke(); this.strokes++ },
            up() { this.drawing = false },
            clear() { this.ctx.clearRect(0, 0, this.$refs.pad.width, this.$refs.pad.height); this.strokes = 0 },
            async submit() {
                this.missing = this.strokes < 5;
                if (this.missing) return;
                if ($wire.paymentChoice === 'unpaid' && ! confirm('Este pedido NO está pagado. ¿Seguro que lo entregas sin pago? Quedará registrado a tu nombre.')) return;
                const signature = this.$refs.pad.toDataURL('image/png');
                const send = (point) => $wire.complete(signature, point);
                {{-- Solo usa el GPS si ya hay permiso (lo dio al salir): nunca pide uno nuevo al entregar. --}}
                const permission = await navigator.permissions?.query({ name: 'geolocation' }).catch(() => null);
                if (! navigator.geolocation || permission?.state !== 'granted') { send(null); return; }
                navigator.geolocation.getCurrentPosition(
                    (p) => send({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy }),
                    () => send(null),
                    { enableHighAccuracy: true, timeout: 6000, maximumAge: 60000 },
                );
            },
        }));
    </script>
    @endscript
</div>
