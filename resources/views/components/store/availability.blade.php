@props(['available' => true, 'immediate' => false, 'compact' => false, 'quantity' => null, 'limited' => false])
@php
    // «¡Últimas N!» solo si de verdad son las únicas: sin proveedor que lo tenga (D-68).
    $fewLeft = $limited && $quantity !== null && $quantity <= 3;
@endphp
{{-- Lenguaje honesto (ADR-004): lo del proveedor es «bajo confirmación», nunca «en stock». --}}
@if (! $available)
    <span {{ $attributes->class('chip bg-rose-50 text-rose-700') }} data-sold-out><span class="size-1.5 rounded-full bg-rose-500"></span>Agotado</span>
@elseif ($immediate && $quantity !== null && $quantity > 0)
    {{-- Stock propio (D-68): el cliente ve cuántas hay; con pocas, «¡Últimas N!». Lo del proveedor nunca se cuenta. --}}
    <span {{ $attributes->class(['chip', 'bg-amber-50 text-amber-800' => $fewLeft, 'bg-emerald-50 text-emerald-700' => ! $fewLeft]) }} data-stock="{{ $quantity }}"><span @class(['size-1.5 rounded-full', 'bg-amber-500' => $fewLeft, 'bg-emerald-500' => ! $fewLeft])></span>{{ $fewLeft ? ($quantity === 1 ? '¡Última unidad!' : "¡Últimas {$quantity}!") : ($compact ? "{$quantity} en stock" : "{$quantity} unidades disponibles") }}{{ $compact ? '' : ' · entrega inmediata' }}</span>
@elseif ($immediate)
    <span {{ $attributes->class('chip bg-emerald-50 text-emerald-700') }}><span class="size-1.5 rounded-full bg-emerald-500"></span>{{ $compact ? 'Entrega inmediata' : 'Disponible · entrega inmediata' }}</span>
@else
    <span {{ $attributes->class('chip bg-volt-50 text-volt-700') }}><x-heroicon-m-bolt class="size-3.5"/>{{ $compact ? 'Disponible' : 'Disponible · confirmamos antes de cobrar' }}</span>
@endif
