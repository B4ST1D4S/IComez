@props([
    /** Valor del método elegido (bank_transfer | cash_on_delivery | custom:clave). */
    'selected' => null,
    /** Método Livewire que recibe el valor elegido, por ejemplo «choosePayment». */
    'action',
    /** La zona permite contra entrega. */
    'codAllowed' => true,
])
@php
    /*
     * Opciones de pago con su explicación (ADR-018). Qué se muestra lo decide el administrador
     * en Configuración comercial (App\Support\PaymentOptions): medios activos que se pueden
     * elegir (incluidos los propios, D-56), y «Pago en línea» / «Paga a cuotas» anunciados como «Pronto» u ocultos.
     */
    $paymentOptions = app(\App\Support\PaymentOptions::class);
    $icons = ['bank_transfer' => 'heroicon-o-building-library', 'cash_on_delivery' => 'heroicon-o-banknotes'];
    $announced = collect([
        'gateway' => ['label' => 'Pago en línea', 'hint' => \App\Enums\PaymentMethod::Gateway->checkoutHint(), 'icon' => 'heroicon-o-credit-card'],
        'installments' => ['label' => 'Paga a cuotas', 'hint' => $paymentOptions->installmentProviders().': compra hoy y paga en cuotas. Sujeto a aprobación.', 'icon' => 'heroicon-o-calendar-days'],
    ])->filter(fn ($option, string $key) => $paymentOptions->isAnnounced($key));
@endphp
<div class="grid gap-2">
    @foreach ($paymentOptions->choices() as $choice)
        @php
            $method = $choice['method'];
            $disabled = $method === \App\Enums\PaymentMethod::CashOnDelivery && ! $codAllowed;
            $active = $selected === $choice['value'];
        @endphp
        <button type="button" wire:key="pay-{{ $choice['value'] }}" @disabled($disabled)
                @unless ($disabled) wire:click="{{ $action }}(@js($choice['value']))" @endunless
                @class([
                    'flex items-start gap-3 rounded-xl border px-3 py-2.5 text-left text-sm transition',
                    'cursor-not-allowed opacity-50' => $disabled,
                    'border-volt-500 bg-volt-50 ring-4 ring-volt-500/10' => $active,
                    'border-ink-200 hover:border-ink-400' => ! $active && ! $disabled,
                    'border-dashed border-ink-200' => $disabled,
                ])>
            <x-dynamic-component :component="$icons[$method->value] ?? 'heroicon-o-wallet'" @class(['mt-0.5 size-5 shrink-0', 'text-volt-600' => $active, 'text-ink-400' => ! $active]) />
            <span class="min-w-0 flex-1">
                <span class="flex items-center gap-2 font-semibold">{{ $choice['label'] }}</span>
                <span class="block text-xs text-ink-500">
                    {{ $disabled ? 'No disponible en tu zona.' : $choice['hint'] }}
                </span>
            </span>
            @if ($active)<x-heroicon-s-check-circle class="size-5 shrink-0 text-volt-600"/>@endif
        </button>
    @endforeach
    {{-- Medios por integrar: se anuncian sin poder elegirse. --}}
    @foreach ($announced as $key => $option)
        <div wire:key="pay-soon-{{ $key }}" class="flex cursor-not-allowed items-start gap-3 rounded-xl border border-dashed border-ink-200 px-3 py-2.5 text-left text-sm opacity-50" aria-disabled="true">
            <x-dynamic-component :component="$option['icon']" class="mt-0.5 size-5 shrink-0 text-ink-400"/>
            <span class="min-w-0 flex-1">
                <span class="flex items-center gap-2 font-semibold">
                    {{ $option['label'] }}
                    <span class="rounded-full bg-ink-100 px-2 py-0.5 text-[10px] font-semibold text-ink-600 uppercase">Pronto</span>
                </span>
                <span class="block text-xs text-ink-500">{{ $option['hint'] }}</span>
            </span>
        </div>
    @endforeach
</div>
