@props(['available' => true, 'immediate' => false, 'compact' => false])
{{-- Lenguaje honesto (ADR-004): lo del proveedor es «bajo confirmación», nunca «en stock». --}}
@if (! $available)
    <span {{ $attributes->class('chip bg-rose-50 text-rose-700') }} data-sold-out><span class="size-1.5 rounded-full bg-rose-500"></span>Agotado</span>
@elseif ($immediate)
    <span {{ $attributes->class('chip bg-emerald-50 text-emerald-700') }}><span class="size-1.5 rounded-full bg-emerald-500"></span>{{ $compact ? 'Entrega inmediata' : 'Disponible · entrega inmediata' }}</span>
@else
    <span {{ $attributes->class('chip bg-volt-50 text-volt-700') }}><x-heroicon-m-bolt class="size-3.5"/>{{ $compact ? 'Disponible' : 'Disponible · confirmamos antes de cobrar' }}</span>
@endif
