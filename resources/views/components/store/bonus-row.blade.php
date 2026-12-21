@props(['bonus' => null, 'pending' => null, 'discount' => 0, 'subtotal' => 0, 'loggedIn' => false])
{{-- Bono de descuento del cliente en el pedido (D-55). Se descuenta de los productos, no del envío. --}}
@if ($bonus)
    <label {{ $attributes->class('flex cursor-pointer items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm text-emerald-800') }} data-bonus-row>
        <input type="checkbox" wire:model.live="useBonus" class="size-4 shrink-0 accent-emerald-600">
        <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 0 1-1.5 1.5H5.25a1.5 1.5 0 0 1-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 1 0 9.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1 1 14.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z"/></svg>
        <span class="min-w-0 flex-1">
            <span class="block font-semibold">Usar tu bono {{ $bonus->code }}</span>
            @if ($bonus->expires_at)<span class="block text-xs opacity-80">Vence el {{ $bonus->expires_at->format('d/m/Y') }}</span>@endif
        </span>
        <span class="shrink-0 font-semibold whitespace-nowrap">{{ $discount > 0 ? '−'.\App\Support\Money::format($discount) : \App\Support\Money::format($bonus->amount) }}</span>
    </label>
@elseif ($pending)
    <p {{ $attributes->class('rounded-xl bg-emerald-50 px-3 py-2.5 text-xs font-medium text-emerald-800') }} data-bonus-row>
        Tienes un bono de {{ \App\Support\Money::format($pending->amount) }}: agrega {{ \App\Support\Money::format(max(0, (int) $pending->min_purchase - $subtotal)) }} más para usarlo.
    </p>
@elseif (! $loggedIn)
    <p {{ $attributes->class('text-xs text-ink-500') }}>
        ¿Tienes bonos? <a href="{{ route('store.login') }}" class="font-semibold text-ink-800 underline underline-offset-2">Inicia sesión</a> o <a href="{{ route('store.register') }}" class="font-semibold text-ink-800 underline underline-offset-2">regístrate</a> para usarlos.
    </p>
@endif
