{{-- Mini módulo de guías del proveedor (D-36): sus entregas por estado, con lo que cobra y lo que transfiere a IComez. --}}
@php
    $cop = fn (int $value) => '$'.number_format($value, 0, ',', '.');
    $localPhone = fn (?string $phone) => $phone !== null && str_starts_with($phone, '57') && strlen($phone) === 12 ? substr($phone, 2) : (string) $phone;
@endphp
<div>
    <h1 class="font-display text-2xl font-semibold tracking-tight">Guías de {{ $supplier->name }}</h1>
    <p class="mt-1 text-sm text-ink-500">
        Aquí llegan las entregas que despachas tú. Marca cada paso y IComez lo ve al instante: <strong>Aceptar</strong>, <strong>Despachada</strong>, <strong>Entregada y cobrada</strong>, <strong>Novedad</strong> o <strong>Devuelta</strong>.
    </p>

    <div class="mt-5 grid gap-3 sm:grid-cols-3">
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">Por despachar</p>
            <p class="mt-1 font-display text-2xl font-semibold">{{ $counts['open'] }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">Cobrado sin transferir</p>
            <p class="mt-1 font-display text-2xl font-semibold">{{ $cop($collected) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs uppercase tracking-wide text-ink-500">Por transferir a IComez</p>
            <p class="mt-1 font-display text-2xl font-semibold text-amber-600">{{ $cop($owed) }}</p>
        </div>
    </div>

    @if ($status)
        <div class="mt-5 rounded-2xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800">{{ $status }}</div>
    @endif

    @if ($problem)
        <div class="mt-5 rounded-2xl bg-rose-50 p-4 text-sm font-medium text-rose-700">{{ $problem }}</div>
    @endif

    <div class="mt-5 flex flex-wrap gap-1 rounded-2xl bg-ink-100 p-1 text-sm font-medium">
        @foreach (\App\Livewire\Supplier\DispatchGuides::TABS as $key => $tabInfo)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class(['rounded-xl px-3 py-1.5', 'bg-surface text-ink-900 shadow-sm' => $tab === $key, 'text-ink-500' => $tab !== $key])>
                {{ $tabInfo['label'] }}
                @if ($counts[$key] > 0)<span class="ml-1 rounded-full bg-ink-200 px-1.5 text-xs">{{ $counts[$key] }}</span>@endif
            </button>
        @endforeach
    </div>

    <div class="mt-4 space-y-4">
        @forelse ($guides as $guide)
            <article wire:key="guide-{{ $guide->id }}" class="card p-5">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-mono text-sm text-ink-500">{{ $guide->code }} · Pedido {{ $guide->order->code }}</p>
                        <p class="mt-0.5 font-display text-lg font-semibold">{{ $guide->customer_name }} · {{ $guide->city }}</p>
                        <p class="text-xs text-ink-500">{{ $guide->payment_method->getLabel() }} · {{ $guide->created_at->timezone('America/Bogota')->format('d/m/Y g:i a') }}</p>
                    </div>
                    <span @class([
                        'rounded-full px-3 py-1 text-xs font-semibold',
                        'bg-amber-100 text-amber-800' => in_array($guide->status->value, ['pending', 'incident']),
                        'bg-sky-100 text-sky-800' => in_array($guide->status->value, ['accepted', 'dispatched']),
                        'bg-emerald-100 text-emerald-800' => $guide->status->value === 'delivered',
                        'bg-rose-100 text-rose-800' => in_array($guide->status->value, ['returned', 'rejected']),
                        'bg-ink-100 text-ink-600' => $guide->status->value === 'cancelled',
                    ])>{{ $guide->status->getLabel() }}@if ($guide->settled_at) · pagada a IComez @endif</span>
                </header>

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
                    <div><p class="text-xs text-ink-500">Valor a cobrar</p><p class="font-semibold">{{ $cop($guide->amount_to_collect) }}</p></div>
                    <div><p class="text-xs text-ink-500">Tu costo</p><p class="font-semibold">{{ $cop($guide->products_cost) }}</p></div>
                    <div><p class="text-xs text-ink-500">Tu domicilio</p><p class="font-semibold">{{ $cop($guide->delivery_fee) }}</p></div>
                    <div><p class="text-xs text-ink-500">Para IComez</p><p class="font-semibold">{{ $cop($guide->amountForIcomez()) }}</p></div>
                </div>

                @if ($guide->status->transitions() !== [] && $guide->status !== \App\Enums\SupplierDispatchStatus::Cancelled)
                    @php
                        $moves = collect($guide->status->transitions())->reject(fn ($state) => in_array($state, [\App\Enums\SupplierDispatchStatus::Pending, \App\Enums\SupplierDispatchStatus::Cancelled], true));
                    @endphp
                    @if ($moves->isNotEmpty())
                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            @if ($moves->contains(fn ($state) => $state->requiresNote()))
                                <input type="text" wire:model="notes.{{ $guide->id }}" maxlength="490" placeholder="Nota (obligatoria para novedad, devolución o sin existencia)" class="field h-10 min-w-0 flex-1">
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

    <div class="mt-4">{{ $guides->links() }}</div>
</div>
