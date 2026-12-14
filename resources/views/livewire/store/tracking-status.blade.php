@use('App\Enums\DeliveryStatus')
@use('App\Enums\LogisticsStatus', 'L')
@use('App\Enums\OrderStatus', 'S')
@php
    $closed = in_array($order->status, [S::Cancelled, S::Completed], true);
    $courierName = $delivery ? \Illuminate\Support\Str::of($delivery->courier->name)->before(' ') : null;
    $arrival = $delivery?->estimatedArrival();
    $canShareLocation = $delivery !== null && $delivery->status->isActive() && ! $closed;
@endphp
{{--
    Se consulta solo mientras la pestaña está visible (no gasta datos en segundo plano):
    cada 10 s con el mensajero en camino, cada 15 s en los demás pasos, y de inmediato
    cuando el cliente vuelve a la pestaña o a la app (el navegador frena los temporizadores
    de las pestañas en segundo plano).
--}}
<section class="card mt-8 p-5 sm:p-8"
    @unless ($closed)
        @if ($onRoute) wire:poll.10s.visible @else wire:poll.15s.visible @endif
        x-data
        x-on:visibilitychange.document="document.hidden || $wire.$refresh()"
        x-on:pageshow.window="$event.persisted && $wire.$refresh()"
    @endunless>
    @if ($order->status === S::Cancelled)
        <div class="flex items-start gap-3 rounded-xl bg-rose-50 p-4 text-rose-800">
            <x-heroicon-o-x-circle class="size-6 shrink-0"/>
            <p>{{ $order->status->customerMessage() }}</p>
        </div>
    @else
        {{-- Progreso total del proceso --}}
        <div class="flex items-baseline justify-between gap-3">
            <p class="text-sm font-semibold text-ink-900">{{ $steps[$step] }}</p>
            <p class="font-display text-sm font-semibold text-volt-600"><span class="text-xl">{{ $processProgress }}%</span> del proceso</p>
        </div>
        <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-ink-100" role="progressbar" aria-valuenow="{{ $processProgress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Avance del pedido">
            <div class="progress-gradient h-full rounded-full transition-all duration-700" style="width: {{ $processProgress }}%"></div>
        </div>

        <ol class="mt-5 grid grid-cols-5 gap-1 sm:gap-2">
            @foreach ($steps as $index => $label)
                <li class="flex flex-col items-center text-center" wire:key="step-{{ $index }}">
                    <span @class([
                        'grid size-9 place-items-center rounded-full text-sm font-semibold transition',
                        'brand-gradient shadow-glow' => $index <= $step,
                        'bg-ink-100 text-ink-400' => $index > $step,
                        'ring-4 ring-volt-500/20' => $index === $step,
                    ])>
                        @if ($index < $step) <x-heroicon-m-check class="size-5"/> @else {{ $index + 1 }} @endif
                    </span>
                    <span @class(['mt-2 text-[11px] leading-tight font-medium sm:text-xs', 'text-ink-900' => $index <= $step, 'text-ink-400' => $index > $step])>{{ $label }}</span>
                </li>
            @endforeach
        </ol>

        {{-- Recorrido del mensajero (ilustración con porcentaje, sin mapa ni ubicación exacta) --}}
        @if ($onRoute)
            <div class="keep-dark relative mt-6 overflow-hidden rounded-2xl bg-ink-950 p-4 text-white sm:p-5" wire:key="route-{{ $routeProgress }}"
                 x-data="{
                    progress: {{ $routeProgress }},
                    rider: { x: 24, y: 92 },
                    place() { const path = this.$refs.route; const point = path.getPointAtLength(path.getTotalLength() * this.progress / 100); this.rider = { x: point.x, y: point.y } },
                 }" x-init="place()">
                <div class="pointer-events-none absolute -top-16 -right-10 size-48 rounded-full bg-volt-600/30 blur-3xl"></div>
                <div class="relative flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-medium tracking-wide text-pulse-300 uppercase">
                            {{ $delivery->status === DeliveryStatus::Issue ? 'Ruta en pausa' : 'En camino' }}
                        </p>
                        <p class="mt-1 font-display text-lg font-semibold">{{ $courierName }} lleva tu pedido</p>
                    </div>
                    <p class="text-right font-display leading-none"><span class="text-4xl font-semibold">{{ $routeProgress }}</span><span class="text-lg">%</span><span class="block pt-1 text-[11px] font-normal text-ink-300">del recorrido</span></p>
                </div>

                <svg viewBox="0 0 320 120" class="relative mt-2 w-full" role="img" aria-label="Recorrido de la entrega: {{ $routeProgress }}%">
                    <defs>
                        <linearGradient id="route-gradient" x1="0" x2="1">
                            <stop offset="0" style="stop-color: var(--color-progress-from)"/><stop offset="1" style="stop-color: var(--color-progress-to)"/>
                        </linearGradient>
                    </defs>
                    <path d="M24 92 C 80 92, 84 30, 150 30 S 236 96, 296 70" fill="none" stroke="rgb(255 255 255 / .14)" stroke-width="10" stroke-linecap="round"/>
                    <path d="M24 92 C 80 92, 84 30, 150 30 S 236 96, 296 70" fill="none" stroke="rgb(255 255 255 / .35)" stroke-width="1.5" stroke-dasharray="4 7"/>
                    <path x-ref="route" d="M24 92 C 80 92, 84 30, 150 30 S 236 96, 296 70" fill="none" stroke="url(#route-gradient)" stroke-width="6" stroke-linecap="round"
                          pathLength="100" stroke-dasharray="{{ $routeProgress }} 100" class="transition-[stroke-dasharray] duration-700"/>
                    {{-- Salida --}}
                    <g transform="translate(24 92)">
                        <circle r="13" fill="#161c30" stroke="#6a5ff5" stroke-width="2"/>
                        <path d="M-6 -1 L0 -6 L6 -1 V6 H-6 Z" fill="#a3a6ff"/>
                    </g>
                    {{-- Destino --}}
                    <g transform="translate(296 70)">
                        <circle r="15" fill="#161c30" stroke="#3dd6ee" stroke-width="2"/>
                        <path d="M-7 1 L0 -6 L7 1 M-5 0 V7 H5 V0" fill="none" stroke="#7ee8f7" stroke-width="2" stroke-linejoin="round"/>
                    </g>
                    {{-- Mensajero --}}
                    <g x-bind:transform="`translate(${rider.x} ${rider.y})`" transform="translate(24 92)" class="transition-transform duration-700">
                        <circle r="17" fill="#ffffff" opacity=".12"><animate attributeName="r" values="14;20;14" dur="2s" repeatCount="indefinite"/></circle>
                        <circle r="12" fill="#ffffff"/>
                        <g transform="translate(-8 -8) scale(.68)" fill="none" stroke="#4c34cd" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="5" cy="17" r="3"/><circle cx="19" cy="17" r="3"/><path d="M8 17h6l3-6h-4l-2-4H8M14 11l-3 6"/>
                        </g>
                    </g>
                </svg>

                <dl class="relative mt-1 grid grid-cols-3 gap-2 text-center text-xs">
                    <div class="rounded-xl bg-white/5 px-2 py-2"><dt class="text-ink-400">Salió</dt><dd class="mt-0.5 font-semibold">{{ $delivery->started_at?->timezone('America/Bogota')->format('g:i a') ?? '—' }}</dd></div>
                    <div class="rounded-xl bg-white/5 px-2 py-2"><dt class="text-ink-400">Llega aprox.</dt><dd class="mt-0.5 font-semibold">{{ $arrival?->timezone('America/Bogota')->format('g:i a') ?? '—' }}</dd></div>
                    <div class="rounded-xl bg-white/5 px-2 py-2"><dt class="text-ink-400">Última señal</dt><dd class="mt-0.5 font-semibold">@if ($delivery->last_located_at === null) Por tiempo @elseif ($delivery->last_located_at->diffInSeconds(now()) < 60) Ahora mismo @else {{ $delivery->last_located_at->locale('es')->diffForHumans(short: true) }} @endif</dd></div>
                </dl>
            </div>
        @elseif ($delivery?->status === DeliveryStatus::Assigned && ! $closed)
            <p class="mt-6 flex items-center gap-3 rounded-xl bg-volt-50 px-4 py-3 text-sm text-volt-900">
                <x-heroicon-o-truck class="size-6 shrink-0 text-volt-600"/>
                {{ $courierName }} será quien te entregue. Te avisamos apenas salga.
            </p>
        @elseif ($delivery?->status === DeliveryStatus::Delivered)
            <p class="mt-6 flex items-center gap-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                <x-heroicon-o-check-badge class="size-6 shrink-0"/>
                Entregado a {{ $delivery->recipient_name }} el {{ $delivery->delivered_at?->timezone('America/Bogota')->translatedFormat('j \d\e F, g:i a') }}.
            </p>
        @endif

        <p class="mt-5 rounded-xl bg-ink-50 px-4 py-3 text-sm text-ink-700">
            @if ($order->logistics_status === L::Incident)
                Tuvimos una novedad con la entrega. Te contactaremos por WhatsApp para resolverla.
            @elseif ($step === 3)
                Tu pedido va en camino a {{ $order->shipping_zone_name }}. Ten tu celular a la mano.
            @elseif ($step === 4)
                ¡Pedido entregado! Gracias por comprar en IComez.
            @else
                {{ $order->status->customerMessage($order->payment_method) }}
            @endif
        </p>

        {{-- Compartir ubicación de entrega (opcional, con autorización del cliente) --}}
        @if ($canShareLocation)
            <div class="mt-4" x-data="{ busy: false, error: null,
                    share() {
                        if (! navigator.geolocation) { this.error = 'Tu navegador no permite compartir la ubicación.'; return; }
                        this.busy = true; this.error = null;
                        navigator.geolocation.getCurrentPosition(
                            (p) => $wire.shareLocation({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy }).finally(() => this.busy = false),
                            () => { this.busy = false; this.error = 'No pudimos leer tu ubicación. Revisa que el GPS esté activo.' },
                            { enableHighAccuracy: true, timeout: 12000 },
                        );
                    } }">
                @if ($locationShared || $delivery->hasDestination())
                    <p class="flex items-center gap-2 text-sm font-medium text-emerald-700"><x-heroicon-o-map-pin class="size-5"/> Recibimos tu ubicación: el mensajero llegará directo.
                        <button type="button" x-on:click="share()" class="font-normal text-ink-500 underline">Actualizar</button></p>
                @else
                    <button type="button" x-on:click="share()" x-bind:disabled="busy" class="btn-ghost w-full">
                        <x-heroicon-o-map-pin class="size-5"/> <span x-text="busy ? 'Leyendo tu ubicación…' : 'Compartir mi ubicación para la entrega'"></span>
                    </button>
                    <p class="mt-1.5 text-center text-xs text-ink-500">Opcional. Solo la ve tu mensajero y se borra al terminar (<a href="{{ route('store.privacy') }}" class="underline">política</a>).</p>
                @endif
                <p class="mt-1.5 text-xs text-rose-600" x-show="error" x-text="error" x-cloak></p>
                @error('location') <p class="mt-1.5 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        @endif
    @endif

    @if ($parcels->isNotEmpty())
        {{-- Envíos que despacha directamente un aliado (D-40): el cliente ve cada paquete sin ver de quién es. --}}
        <div class="mt-6 rounded-2xl border border-ink-200/70 p-4">
            <p class="text-sm font-semibold">{{ $parcels->count() > 1 || $parcelsArePartial ? 'Tu pedido llega en partes' : 'Tu envío' }}</p>
            <ul class="mt-3 grid gap-3">
                @foreach ($parcels as $parcel)
                    <li class="flex items-start gap-3 text-sm">
                        <x-dynamic-component :component="$parcel->status->getIcon()" @class(['mt-0.5 size-5 shrink-0', 'text-emerald-600' => $parcel->status === \App\Enums\SupplierDispatchStatus::Delivered, 'text-rose-600' => in_array($parcel->status->value, ['incident', 'returned', 'rejected']), 'text-volt-600' => ! in_array($parcel->status->value, ['delivered', 'incident', 'returned', 'rejected'])])/>
                        <div class="min-w-0">
                            <p class="font-medium">{{ $parcel->status->customerLabel() }}</p>
                            <p class="text-ink-500">{{ collect($parcel->items)->map(fn ($item) => $item['quantity'].' × '.$item['name'])->implode(', ') }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($parcelsArePartial)
                <p class="mt-3 text-xs text-ink-500">El resto de tu pedido sigue el avance de arriba.</p>
            @endif
        </div>
    @endif

    @if ($shipment)
        {{-- Guía de la transportadora (ADR-018). --}}
        <div class="mt-6 flex items-center gap-3 rounded-2xl border border-ink-200/70 p-4">
            <x-heroicon-o-truck class="size-6 shrink-0 text-volt-600"/>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold">Guía {{ $shipment->carrier }}</p>
                <p class="font-mono text-sm text-ink-600">{{ $shipment->tracking_number }}</p>
            </div>
            @if ($url = $shipment->trackingUrl())
                <a href="{{ $url }}" target="_blank" rel="noopener" class="btn-ghost py-2 text-sm">Rastrear</a>
            @endif
        </div>
    @endif

    @if ($canPay)
        {{-- Pago y comprobante (ADR-018): sin chats de ida y vuelta. --}}
        <div class="mt-6 rounded-2xl border border-volt-200 bg-volt-50/50 p-4 sm:p-5">
            <p class="font-display text-lg font-semibold">Paga {{ \App\Support\Money::format($order->balanceDue()) }}</p>
            @php
                // Logos oficiales de los medios con datos cargados (archivos en public/images/pagos).
                $paymentLogos = collect(['nequi' => ['Nequi', $order->organization->nequi_number], 'bre-b' => ['Bre-B', $order->organization->bre_b_key]])
                    ->filter(fn (array $method, string $file) => filled($method[1]) && file_exists(public_path("images/pagos/{$file}.png")));
            @endphp
            @if ($paymentDetails && $paymentLogos->isNotEmpty())
                <div class="mt-3 flex items-center gap-3">
                    @foreach ($paymentLogos as $file => $method)
                        <img src="{{ asset("images/pagos/{$file}.png") }}" alt="{{ $method[0] }}" class="h-8 w-auto rounded-md bg-white p-1" loading="lazy">
                    @endforeach
                </div>
            @endif
            @if ($paymentDetails)
                <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-ink-700">{{ $paymentDetails }}</p>
            @else
                <p class="mt-1 text-sm text-ink-600">Te enviamos los datos de pago por WhatsApp.</p>
            @endif

            @if ($proofSent || $proofInReview)
                <p class="mt-4 flex items-center gap-2 rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">
                    <x-heroicon-o-check-circle class="size-5"/> Recibimos tu comprobante. Lo estamos revisando y te avisamos.
                </p>
            @else
                <form wire:submit="submitProof" class="mt-4 space-y-2">
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed border-ink-300 bg-surface p-3 text-sm">
                        <x-heroicon-o-arrow-up-tray class="size-5 shrink-0 text-volt-600"/>
                        <span class="min-w-0 flex-1 truncate">{{ $proof ? $proof->getClientOriginalName() : 'Sube la foto o el PDF del comprobante' }}</span>
                        <input type="file" wire:model="proof" accept="image/*,application/pdf" class="sr-only">
                    </label>
                    <input type="text" wire:model="proofReference" class="field" placeholder="Número de transacción (opcional)" maxlength="80">
                    @error('proof') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    <button type="submit" class="btn-primary w-full justify-center" wire:loading.attr="disabled" wire:target="proof,submitProof">
                        <span wire:loading.remove wire:target="proof,submitProof">Enviar comprobante</span>
                        <span wire:loading wire:target="proof,submitProof">Enviando…</span>
                    </button>
                </form>
            @endif
        </div>
    @endif

    <div class="mt-5 flex flex-wrap items-center gap-2 text-xs">
        <span class="chip bg-ink-100 text-ink-700">Pago: {{ $order->payment_status->getLabel() }}</span>
        <span class="chip bg-ink-100 text-ink-700">{{ $order->payment_method->getLabel() }}</span>
        @unless ($closed)
            <span class="ml-auto flex items-center gap-1.5 text-ink-400">
                <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60"></span><span class="relative inline-flex size-2 rounded-full bg-emerald-500"></span></span>
                Se actualiza solo
            </span>
        @endunless
    </div>
</section>
