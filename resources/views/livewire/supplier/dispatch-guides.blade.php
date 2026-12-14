{{-- Mini módulo de guías del proveedor (D-36): sus entregas por estado, con lo que cobra y lo que transfiere a IComez. --}}
@php
    $cop = fn (int $value) => '$'.number_format($value, 0, ',', '.');
    $localPhone = fn (?string $phone) => $phone !== null && str_starts_with($phone, '57') && strlen($phone) === 12 ? substr($phone, 2) : (string) $phone;
@endphp
<div>
    <h1 class="font-display text-2xl font-semibold tracking-tight">Guías de {{ $supplier->name }}</h1>
    <p class="mt-1 text-sm text-ink-500">
        @switch ($access)
            @case (\App\Enums\DispatchAccessRole::Courier)
                Tus entregas. Llama al cliente antes de salir; marca <strong>Despachada</strong>, <strong>Entregada y cobrada</strong> o <strong>Novedad</strong> y IComez lo ve al instante.
                @break
            @case (\App\Enums\DispatchAccessRole::Payments)
                Lo cobrado en las entregas. Cuando le transfieras a IComez, marca las guías y pulsa <strong>Ya transferí a IComez</strong>.
                @break
            @default
                Aquí llegan las entregas que despachas tú. Marca cada paso y IComez lo ve al instante: <strong>Aceptar</strong>, <strong>Despachada</strong>, <strong>Entregada y cobrada</strong>, <strong>Novedad</strong> o <strong>Devuelta</strong>.
        @endswitch
    </p>

    <div @class(['mt-5 grid gap-3', 'sm:grid-cols-3' => $access->seesMoney(), 'grid-cols-3' => ! $access->seesMoney()])>
        @if (isset($counts['open']))
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">Por despachar</p>
            <p class="mt-1 font-display text-2xl font-semibold">{{ $counts['open'] }}</p>
        </div>
        @endif
        @if (! $access->seesMoney())
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">En camino</p>
            <p class="mt-1 font-display text-2xl font-semibold">{{ $counts['dispatched'] }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">Novedad</p>
            <p class="mt-1 font-display text-2xl font-semibold text-rose-600">{{ $counts['incident'] }}</p>
        </div>
        @else
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">Cobrado sin transferir</p>
            <p class="mt-1 font-display text-2xl font-semibold">{{ $cop($collected) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">Por transferir a IComez</p>
            <p class="mt-1 font-display text-2xl font-semibold text-amber-600">{{ $cop($owed) }}</p>
        </div>
        @endif
    </div>

    @if ($status)
        <div class="mt-5 rounded-2xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800">{{ $status }}</div>
    @endif

    @if ($problem)
        <div class="mt-5 rounded-2xl bg-rose-50 p-4 text-sm font-medium text-rose-700">{{ $problem }}</div>
    @endif

    <div class="mt-5 flex flex-wrap gap-1 rounded-2xl bg-ink-100 p-1 text-sm font-medium">
        @foreach (collect(\App\Livewire\Supplier\DispatchGuides::TABS)->only($access->tabs()) as $key => $tabInfo)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class(['rounded-xl px-3 py-1.5', 'bg-surface text-ink-900 shadow-sm' => $tab === $key, 'text-ink-500' => $tab !== $key])>
                {{ $tabInfo['label'] }}
                @if ($counts[$key] > 0)<span class="ml-1 rounded-full bg-ink-200 px-1.5 text-xs">{{ $counts[$key] }}</span>@endif
            </button>
        @endforeach
    </div>

    @if ($tab === 'to_pay' && $guides->isNotEmpty() && $access->canReportPayment())
        {{-- «Ya transferí a IComez» (D-40): marca las guías y deja la observación del pago. --}}
        {{-- Seleccionar todas y total en vivo (D-45): se suma al marcar, sin esperar al servidor. --}}
        <div class="sticky top-20 z-10 mt-4 rounded-2xl border border-volt-200 bg-surface/95 p-4 shadow-sm backdrop-blur"
             x-data="{
                amounts: @js($guides->mapWithKeys(fn ($guide) => [(string) $guide->id => $guide->amountForIcomez()])),
                money: new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0 }),
                get chosen() { return ($wire.selected || []).map(String).filter((id) => id in this.amounts) },
                get total() { return this.chosen.reduce((sum, id) => sum + this.amounts[id], 0) },
                get all() { return this.chosen.length === Object.keys(this.amounts).length },
                toggleAll(on) { $wire.selected = on ? Object.keys(this.amounts) : [] },
             }">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="inline-flex cursor-pointer items-center gap-3 text-sm font-semibold">
                    <input type="checkbox" class="size-5 accent-volt-600" :checked="all" x-on:change="toggleAll($event.target.checked)">
                    Seleccionar todas
                </label>
                <p class="text-sm">
                    <span class="text-ink-500" x-text="chosen.length === 1 ? '1 guía · total a transferir' : chosen.length + ' guías · total a transferir'"></span>
                    <strong class="ml-1 font-display text-xl text-amber-600" x-text="'$' + money.format(total)">$0</strong>
                </p>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <input type="text" wire:model="paymentNote" maxlength="490" placeholder="¿Cómo pagaste? Nequi 300…, ref. 12345, 14/12" class="field h-11 min-w-0 flex-1">
                <button type="button" wire:click="reportPayment" wire:loading.attr="disabled" x-bind:disabled="chosen.length === 0" class="btn-primary h-11 disabled:opacity-50">
                    <x-heroicon-o-banknotes class="size-5"/>
                    <span x-text="chosen.length ? 'Ya transferí $' + money.format(total) + ' a IComez' : 'Marca las guías que pagaste'">Ya transferí a IComez</span>
                </button>
            </div>
            <p class="mt-2 text-xs text-ink-500">Por transferir en total: {{ $cop($owed) }}</p>
        </div>
    @endif

    <div class="mt-4 space-y-4">
        @forelse ($guides as $guide)
            <article wire:key="guide-{{ $guide->id }}" class="card p-5">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        @if ($tab === 'to_pay' && $access->canReportPayment())
                            <input type="checkbox" wire:model="selected" value="{{ $guide->id }}" class="mt-1 size-5 accent-volt-600" aria-label="Marcar {{ $guide->code }} como transferida">
                        @endif
                    <div>
                        <p class="font-mono text-sm text-ink-500">{{ $guide->code }} · Pedido {{ $guide->order->code }}</p>
                        <p class="mt-0.5 font-display text-lg font-semibold">{{ $guide->customer_name }} · {{ $guide->city }}</p>
                        <p class="text-xs text-ink-500">{{ $guide->payment_method->getLabel() }} · {{ $guide->created_at->timezone('America/Bogota')->format('d/m/Y g:i a') }}</p>
                    </div>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                    <span @class([
                        'rounded-full px-3 py-1 text-xs font-semibold',
                        'bg-amber-100 text-amber-800' => in_array($guide->status->value, ['pending', 'incident']),
                        'bg-sky-100 text-sky-800' => in_array($guide->status->value, ['accepted', 'dispatched']),
                        'bg-emerald-100 text-emerald-800' => $guide->status->value === 'delivered',
                        'bg-rose-100 text-rose-800' => in_array($guide->status->value, ['returned', 'rejected']),
                        'bg-ink-100 text-ink-600' => $guide->status->value === 'cancelled',
                    ])>{{ $guide->status->getLabel() }}@if ($guide->settled_at) · pago confirmado por IComez @elseif ($guide->payment_reported_at) · pago reportado, IComez confirmando @endif</span>
                    {{-- Atajos a un toque (D-43): imprimir, llamar, WhatsApp y mapa, siempre a la vista. --}}
                    <div class="flex flex-wrap justify-end gap-1.5">
                        <a href="{{ $token ? route('supplier.dispatches.print', [$token, $guide->id]) : route('dispatches.print', $guide->id) }}" target="_blank" rel="noopener"
                           class="inline-flex h-10 items-center gap-2 rounded-xl bg-volt-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-volt-700" title="Imprimir guía">
                            <x-heroicon-o-printer class="size-5"/> Imprimir
                        </a>
                        <a href="tel:{{ $localPhone($guide->customer_phone) }}" class="inline-flex size-10 items-center justify-center rounded-xl border border-ink-200 text-ink-700 transition hover:bg-ink-50" title="Llamar al cliente" aria-label="Llamar al cliente">
                            <x-heroicon-o-phone class="size-5"/>
                        </a>
                        @if ($wa = \App\Support\WhatsApp::link($guide->customer_phone, 'Hola '.$guide->customer_name.', te escribimos por tu pedido de '.$guide->company_name.'.'))
                            <a href="{{ $wa }}" target="_blank" rel="noopener" class="inline-flex size-10 items-center justify-center rounded-xl border border-ink-200 text-emerald-600 transition hover:bg-emerald-50" title="WhatsApp al cliente" aria-label="WhatsApp al cliente">
                                <x-heroicon-o-chat-bubble-left-right class="size-5"/>
                            </a>
                        @endif
                        @if ($mapUrl = $guide->order->deliveryMapUrl())
                            <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="inline-flex size-10 items-center justify-center rounded-xl border border-ink-200 text-sky-600 transition hover:bg-sky-50" title="Ver ubicación" aria-label="Ver ubicación">
                                <x-heroicon-o-map-pin class="size-5"/>
                            </a>
                        @endif
                    </div>
                    </div>
                </header>
                @if ($guide->payment_report_note)
                    <p class="mt-2 text-sm text-ink-600">Tu observación del pago: {{ $guide->payment_report_note }} ({{ $guide->payment_reported_at?->timezone('America/Bogota')->format('d/m/Y g:i a') }})</p>
                @endif

                {{-- Mensajero de la guía y envío por WhatsApp al mensajero y al proveedor (D-47). --}}
                @php
                    $guideService = app(\App\Domain\Orders\SupplierDispatches::class);
                    $courierWa = $guide->courier !== null ? $guideService->courierWhatsappLink($guide) : null;
                    $canAssign = $access->canAssignCourier() && $guide->status->isOpen();
                @endphp
                <div class="mt-4 flex flex-wrap items-center gap-2 rounded-2xl border border-ink-200 p-3 text-sm">
                    <x-heroicon-o-truck class="size-5 text-ink-500"/>
                    <span class="font-medium">Mensajero:</span>
                    @if ($canAssign)
                        <select wire:key="courier-{{ $guide->id }}-{{ $guide->courier_contact_id }}" wire:change="assignCourier({{ $guide->id }}, $event.target.value)" class="field h-11 w-auto min-w-52 py-0 leading-normal" aria-label="Mensajero de {{ $guide->code }}">
                            <option value="">Sin asignar</option>
                            @if ($courierOptions['supplier'] !== [])
                                <optgroup label="Mensajeros del proveedor">
                                    @foreach ($courierOptions['supplier'] as $value => $name)
                                        <option value="{{ $value }}" @selected('c:'.$guide->courier_contact_id === $value)>{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if ($courierOptions['icomez'] !== [])
                                <optgroup label="Mensajeros de IComez">
                                    @foreach ($courierOptions['icomez'] as $value => $name)
                                        <option value="{{ $value }}">{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                        <button type="button" wire:click="startNewCourier({{ $guide->id }})" class="inline-flex h-11 items-center gap-1.5 rounded-xl border border-volt-300 px-3 text-sm font-semibold text-volt-700 transition hover:bg-volt-50" title="Crear un mensajero rápido">
                            <x-heroicon-o-user-plus class="size-5"/> Nuevo mensajero
                        </button>
                    @else
                        <span>{{ $guide->courier?->name ?? 'Sin asignar' }}@if ($myContactId !== null && $guide->courier_contact_id === $myContactId) (tú)@endif</span>
                    @endif
                    {{-- «Enviar al mensajero» siempre a la vista: sin mensajero abre el alta rápida. --}}
                    @if ($access->canAssignCourier() && $guide->status->isOpen())
                        <div class="ml-auto flex flex-wrap items-center gap-2">
                            @if ($courierWa !== null)
                                <a href="{{ $courierWa }}" target="_blank" rel="noopener" wire:click="courierSent({{ $guide->id }})"
                                   class="inline-flex h-11 items-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700" title="Enviar la guía por WhatsApp al mensajero">
                                    <x-heroicon-o-chat-bubble-left-right class="size-5"/> Enviar al mensajero
                                </a>
                            @else
                                @if ($guide->courier !== null)
                                    <span class="text-xs text-amber-600">{{ $guide->courier->name }} no tiene celular registrado.</span>
                                @endif
                                <button type="button" wire:click="startNewCourier({{ $guide->id }})"
                                        class="inline-flex h-11 items-center gap-2 rounded-xl border border-emerald-400 px-4 text-sm font-semibold text-emerald-600 transition hover:bg-emerald-50" title="Primero elige o crea el mensajero">
                                    <x-heroicon-o-chat-bubble-left-right class="size-5"/> Enviar al mensajero
                                </button>
                            @endif
                        </div>
                    @endif
                    @if ($guide->courier_sent_at && $guide->courier)
                        <p class="w-full text-xs text-ink-500">Guía enviada a {{ $guide->courier->name }} el {{ $guide->courier_sent_at->timezone('America/Bogota')->format('d/m g:i a') }}.</p>
                    @endif
                    @if ($addingCourierFor === $guide->id)
                        <div class="flex w-full flex-wrap items-center gap-2 pt-1">
                            <input type="text" wire:model="newCourierName" maxlength="120" placeholder="Nombre del mensajero" class="field h-10 min-w-0 flex-1">
                            <input type="tel" wire:model="newCourierPhone" maxlength="20" placeholder="Celular (WhatsApp)" class="field h-10 w-44">
                            <button type="button" wire:click="addCourier" wire:loading.attr="disabled" class="btn-primary h-10">
                                <x-heroicon-o-user-plus class="size-5"/> Guardar y asignar
                            </button>
                            <button type="button" wire:click="cancelNewCourier" class="btn-ghost h-10">Cancelar</button>
                        </div>
                    @endif
                </div>

                <dl class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs uppercase tracking-wide text-ink-500">Dirección / barrio</dt><dd>{{ $guide->address }}{{ $guide->neighborhood ? ', '.$guide->neighborhood : '' }}@if ($mapUrl = $guide->order->deliveryMapUrl()) · <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="font-medium text-volt-600 underline">Ver ubicación</a>@endif</dd></div>
                    <div><dt class="text-xs uppercase tracking-wide text-ink-500">Número del cliente</dt><dd><a class="underline" href="tel:{{ $localPhone($guide->customer_phone) }}">{{ $localPhone($guide->customer_phone) }}</a></dd></div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs uppercase tracking-wide text-ink-500">Productos</dt>
                        <dd>
                            @foreach ($guide->items as $item)
                                <div>ID <strong>{{ $item['reference'] }}</strong> — {{ $item['name'] }} × {{ $item['quantity'] }}</div>
                            @endforeach
                        </dd>
                    </div>
                    <div><dt class="text-xs uppercase tracking-wide text-ink-500">Empresa</dt><dd>{{ $guide->company_name }} · {{ $localPhone($guide->company_phone) }}</dd></div>
                    <div><dt class="text-xs uppercase tracking-wide text-ink-500">Notas / novedades</dt><dd>{{ $guide->last_note ?: ($guide->notes ?: 'Sin novedad') }}</dd></div>
                </dl>

                <div class="mt-4 grid grid-cols-2 gap-3 rounded-2xl bg-ink-50 p-4 text-sm sm:grid-cols-4">
                    <div><p class="text-xs text-ink-500">Valor a cobrar</p><p class="font-semibold">{{ $cop($guide->amount_to_collect) }}</p>
                        <p class="text-xs text-ink-500">Productos {{ $cop($guide->amount_to_collect - $guide->shipping_charged) }} + envío {{ $cop($guide->shipping_charged) }}</p></div>
                    @if ($access->seesMoney())
                    <div><p class="text-xs text-ink-500">Tu costo</p><p class="font-semibold">{{ $cop($guide->products_cost) }}</p></div>
                    <div><p class="text-xs text-ink-500">Tu domicilio</p><p class="font-semibold">{{ $cop($guide->delivery_fee) }}</p></div>
                    <div><p class="text-xs text-ink-500">Para IComez</p><p class="font-semibold">{{ $cop($guide->amountForIcomez()) }}</p></div>
                    @endif
                </div>

                @if ($guide->status->isOpen() || $guide->nextStates() !== [])
                    @php
                        $moves = collect($guide->nextStates())->reject(fn ($state) => in_array($state, [\App\Enums\SupplierDispatchStatus::Pending, \App\Enums\SupplierDispatchStatus::Cancelled], true))->filter(fn ($state) => $access->canMoveTo($state));
                        $canNote = $guide->status->isOpen() && $access->canAnnotate();
                    @endphp
                    @if ($moves->isNotEmpty() || $canNote)
                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            <input type="text" wire:model="notes.{{ $guide->id }}" maxlength="490" placeholder="Nota: no contesta, quién recibe, punto seguro, hora acordada…" class="field h-10 min-w-0 flex-1">
                            @if ($canNote)
                                <button type="button" wire:click="annotate({{ $guide->id }})" wire:loading.attr="disabled" class="btn-ghost h-10">Solo anotar</button>
                            @endif
                            @foreach ($moves as $state)
                                <button type="button" wire:click="move({{ $guide->id }}, '{{ $state->value }}')" wire:loading.attr="disabled"
                                    @class(['h-10', 'btn-primary' => in_array($state->value, ['accepted', 'dispatched', 'delivered']), 'btn-ghost' => ! in_array($state->value, ['accepted', 'dispatched', 'delivered'])])>
                                    {{ $state->actionLabel() }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                @endif

                @if (($guide->history ?? []) !== [])
                    <details class="mt-4 text-sm">
                        <summary class="cursor-pointer text-ink-500">Historial</summary>
                        <ol class="mt-2 space-y-1">
                            @foreach (array_reverse($guide->history) as $entry)
                                <li class="text-ink-600">
                                    {{ \Illuminate\Support\Carbon::parse($entry['at'])->timezone('America/Bogota')->format('d/m g:i a') }} ·
                                    <strong>{{ \App\Enums\SupplierDispatchStatus::tryFrom($entry['to'])?->getLabel() ?? $entry['to'] }}</strong>
                                    · {{ $entry['by'] ?? '' }}{{ ($entry['note'] ?? null) ? ' — '.$entry['note'] : '' }}
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </article>
        @empty
            <div class="card p-6 text-center text-sm text-ink-500">No tienes guías en «{{ \App\Livewire\Supplier\DispatchGuides::TABS[$tab]['label'] }}».</div>
        @endforelse
    </div>

    <x-load-more :paginator="$guides" noun="guías"/>
</div>
