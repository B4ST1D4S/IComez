@php
    /** @var array $progress */
    $order = $getRecord();
    $progress = \App\Domain\Orders\OrderProgress::for($order);
    $balance = $order->balanceDue();
    $toApprove = $order->payments->where('status', \App\Enums\PaymentRecordStatus::PendingReview)->count();
    $cop = fn (int $value) => '$'.number_format($value, 0, ',', '.');
    $icons = ['done' => 'heroicon-m-check', 'blocked' => 'heroicon-m-exclamation-triangle', 'waiting' => 'heroicon-m-clock'];
@endphp
{{-- Línea de progreso del pedido: dónde va, qué falta y qué hacer ahora. --}}
{{-- La ficha se refresca sola cada 10 s y al volver a la pestaña: lo que hacen el mensajero, el cliente o el proveedor se ve sin recargar. --}}
<div class="icz-prog icz-prog-{{ $progress['tone'] }}"
    @unless (in_array($order->status, [\App\Enums\OrderStatus::Completed, \App\Enums\OrderStatus::Cancelled], true))
        wire:poll.10s
        x-data x-on:visibilitychange.document="document.hidden || $wire.$refresh()"
    @endunless
>
    <style>
        .icz-prog { display: flex; flex-direction: column; gap: 1rem; }
        .icz-prog-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem 1rem; }
        .icz-prog-title { display: flex; align-items: center; gap: .6rem; }
        .icz-prog-dot { width: .75rem; height: .75rem; border-radius: 999px; background: var(--tone-500); box-shadow: 0 0 0 4px color-mix(in oklab, var(--tone-500) 25%, transparent); flex: none; }
        .icz-prog-headline { font-family: 'Sora', 'Inter', sans-serif; font-size: 1.2rem; font-weight: 700; letter-spacing: -.02em; }
        .icz-prog-pct { font-size: .8rem; font-weight: 600; color: var(--gray-500); white-space: nowrap; }
        .icz-prog-next { display: flex; gap: .5rem; align-items: flex-start; padding: .6rem .8rem; border-radius: .75rem; font-size: .875rem;
            background: color-mix(in oklab, var(--tone-500) 12%, transparent); color: var(--tone-700); }
        .dark .icz-prog-next { color: var(--tone-300); }
        .icz-prog-next svg { width: 1.1rem; height: 1.1rem; flex: none; margin-top: .1rem; }
        .icz-facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        @media (min-width: 768px) { .icz-facts { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .icz-fact { border-radius: .75rem; padding: .5rem .75rem; background: color-mix(in oklab, var(--gray-400) 10%, transparent); min-width: 0; }
        .icz-fact dt { font-size: .7rem; color: var(--gray-500); }
        .icz-fact dd { font-size: .95rem; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .icz-fact dd small { display: block; font-size: .72rem; font-weight: 500; color: var(--gray-500); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .icz-fact.is-due dd { color: var(--danger-600); }
        .dark .icz-fact.is-due dd { color: var(--danger-400); }
        .icz-fact a { color: var(--primary-600); }
        .dark .icz-fact a { color: var(--primary-400); }
        .icz-prog-bar { height: .35rem; border-radius: 999px; background: color-mix(in oklab, var(--gray-400) 25%, transparent); overflow: hidden; }
        .icz-prog-bar > span { display: block; height: 100%; border-radius: inherit; background: var(--tone-500); transition: width .4s; }
        .icz-steps { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: 0; list-style: none; margin: 0; padding: 0; }
        .icz-step { position: relative; display: flex; flex-direction: column; align-items: center; text-align: center; gap: .3rem; padding: 0 .2rem; min-width: 0; }
        .icz-step::before { content: ''; position: absolute; top: .9rem; right: 50%; width: 100%; height: 2px; background: color-mix(in oklab, var(--gray-400) 35%, transparent); z-index: 0; }
        .icz-step:first-child::before { display: none; }
        .icz-step.is-done::before, .icz-step.is-current::before, .icz-step.is-blocked::before, .icz-step.is-waiting::before { background: var(--success-500); }
        .icz-step-mark { position: relative; z-index: 1; display: grid; place-items: center; width: 1.8rem; height: 1.8rem; border-radius: 999px; font-size: .75rem; font-weight: 700;
            background: var(--gray-100); color: var(--gray-500); border: 2px solid color-mix(in oklab, var(--gray-400) 45%, transparent); }
        .dark .icz-step-mark { background: var(--gray-800); }
        .icz-step-mark svg { width: 1rem; height: 1rem; }
        .icz-step.is-done .icz-step-mark { background: var(--success-500); border-color: var(--success-500); color: white; }
        .icz-step.is-current .icz-step-mark { background: var(--primary-500); border-color: var(--primary-500); color: white; animation: icz-pulse 1.8s ease-out infinite; }
        .icz-step.is-waiting .icz-step-mark { background: color-mix(in oklab, var(--warning-500) 18%, transparent); border-color: var(--warning-500); color: var(--warning-600); }
        .icz-step.is-blocked .icz-step-mark { background: var(--danger-500); border-color: var(--danger-500); color: white; }
        .icz-step-label { font-size: .8rem; font-weight: 600; line-height: 1.2; }
        .icz-step.is-todo .icz-step-label { color: var(--gray-500); font-weight: 500; }
        .icz-step.is-current .icz-step-label { color: var(--primary-600); }
        .dark .icz-step.is-current .icz-step-label { color: var(--primary-400); }
        .icz-step.is-blocked .icz-step-label { color: var(--danger-600); }
        .icz-step-detail { font-size: .7rem; line-height: 1.25; color: var(--gray-500); overflow-wrap: anywhere; }
        @keyframes icz-pulse { 0% { box-shadow: 0 0 0 0 color-mix(in oklab, var(--primary-500) 55%, transparent); } 100% { box-shadow: 0 0 0 .6rem transparent; } }
        @media (max-width: 640px) {
            /* En el celular solo se lee el paso actual; los demás quedan como puntos. */
            .icz-step-detail { display: none; }
            .icz-step.is-done .icz-step-label, .icz-step.is-todo .icz-step-label { display: none; }
            .icz-step-label { font-size: .7rem; }
            .icz-step-mark { width: 1.5rem; height: 1.5rem; }
            .icz-step::before { top: .75rem; }
        }
        @foreach (['success', 'warning', 'danger', 'info', 'gray'] as $tone)
            .icz-prog-{{ $tone }} { --tone-300: var(--{{ $tone }}-300); --tone-500: var(--{{ $tone }}-500); --tone-700: var(--{{ $tone }}-700); }
        @endforeach
    </style>

    <div class="icz-prog-head">
        <div class="icz-prog-title">
            <span class="icz-prog-dot"></span>
            <span class="icz-prog-headline">{{ $progress['headline'] }}</span>
        </div>
        @if ($progress['total'] > 0)
            <span class="icz-prog-pct">{{ $progress['done'] }} de {{ $progress['total'] }} pasos · {{ $progress['percent'] }} %</span>
        @endif
    </div>

    {{-- Datos clave a la vista: así no hace falta bajar ni una tarjeta de «Estados». --}}
    <dl class="icz-facts">
        <div class="icz-fact">
            <dt>Cliente</dt>
            <dd>{{ $order->customer_name }}<small><a href="https://wa.me/{{ $order->customer_phone }}" target="_blank" rel="noopener">WhatsApp {{ $order->customer_phone }}</a></small></dd>
        </div>
        <div class="icz-fact">
            <dt>Total</dt>
            <dd>{{ $cop($order->total) }}<small>{{ $order->items->sum('quantity') }} {{ $order->items->sum('quantity') === 1 ? 'producto' : 'productos' }} · envío {{ $order->shipping_fee === 0 ? 'gratis' : $cop($order->shipping_fee) }}</small></dd>
        </div>
        <div @class(['icz-fact', 'is-due' => $balance > 0 && $order->status !== \App\Enums\OrderStatus::Cancelled])>
            <dt>Saldo</dt>
            <dd>{{ $balance > 0 ? $cop($balance) : 'Pagado' }}<small>{{ $toApprove > 0 ? $toApprove.' '.($toApprove === 1 ? 'pago' : 'pagos').' por aprobar (pestaña Pagos)' : $order->payment_status->getLabel() }}</small></dd>
        </div>
        <div class="icz-fact">
            <dt>Método de pago</dt>
            <dd>{{ $order->payment_method->getLabel() }}<small>{{ $order->channel->getLabel() }}{{ $order->seller ? ' · '.$order->seller->name : '' }}</small></dd>
        </div>
    </dl>

    @if ($progress['total'] > 0)
        <div class="icz-prog-bar" role="progressbar" aria-valuenow="{{ $progress['percent'] }}" aria-valuemin="0" aria-valuemax="100">
            <span style="width: {{ $progress['percent'] }}%"></span>
        </div>
    @endif

    <ol class="icz-steps">
        @foreach ($progress['steps'] as $index => $step)
            <li class="icz-step is-{{ $step['state'] }}" title="{{ $step['label'] }}{{ $step['detail'] ? ': '.$step['detail'] : '' }}">
                <span class="icz-step-mark">
                    @if (isset($icons[$step['state']]))
                        <x-filament::icon :icon="$icons[$step['state']]"/>
                    @else
                        {{ $index + 1 }}
                    @endif
                </span>
                <span class="icz-step-label">{{ $step['label'] }}</span>
                @if ($step['detail'])
                    <span class="icz-step-detail">{{ $step['detail'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>

    @if ($progress['next'])
        <div class="icz-prog-next">
            <x-filament::icon icon="heroicon-m-arrow-right-circle"/>
            <span><strong>{{ $progress['total'] > 0 ? 'Siguiente:' : 'Motivo:' }}</strong> {{ $progress['next'] }}</span>
        </div>
    @endif
</div>
