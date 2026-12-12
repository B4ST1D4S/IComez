{{-- Liquidación de una comisión sobre la ganancia (D-33). Solo personal con permiso de ver costos. --}}
@php
    $cop = fn (?int $value) => \App\Filament\Support\Fields::cop((int) $value);
    $source = match ($breakdown['shipping_cost_source'] ?? null) {
        'registered' => 'costo registrado',
        'zone' => 'tarifa de la zona (envío gratis)',
        default => 'lo que pagó el cliente',
    };
    $rows = [
        ['Venta de productos', $breakdown['sale'] ?? 0, false],
        ['IVA', $breakdown['tax'] ?? 0, true],
        ['Costo del proveedor', $breakdown['supplier_cost'] ?? 0, true],
        ['Gastos (flete, empaque, pasarela, envío incluido, otros)', $breakdown['expenses'] ?? 0, true],
        ['Descuentos (sin IVA)', $breakdown['discount'] ?? 0, true],
        ['Mensajería que asumió la tienda · '.$source, $breakdown['shipping_absorbed'] ?? 0, true],
    ];
    $rateLabel = $rate === null ? 'sin %' : rtrim(rtrim((string) $rate, '0'), '.').' %';
@endphp
<div class="space-y-3 text-sm">
    <table class="w-full">
        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($rows as [$label, $value, $subtract])
                <tr>
                    <td class="py-1.5 pe-3 text-gray-600 dark:text-gray-400">{{ $subtract ? '−' : '' }} {{ $label }}</td>
                    <td class="py-1.5 text-end tabular-nums">{{ $subtract && $value > 0 ? '−' : '' }}{{ $cop($value) }}</td>
                </tr>
            @endforeach
            <tr class="font-semibold">
                <td class="py-2 pe-3">= Ganancia{{ ($breakdown['profit'] ?? 0) < 0 ? ' (pérdida: no genera comisión)' : '' }}</td>
                <td class="py-2 text-end tabular-nums">{{ $cop($breakdown['profit'] ?? 0) }}</td>
            </tr>
            <tr class="font-bold">
                <td class="py-2 pe-3">Comisión {{ $rateLabel }}{{ $pending ? ' · estimada' : '' }}</td>
                <td class="py-2 text-end tabular-nums">{{ $cop($estimate['amount']) }}</td>
            </tr>
        </tbody>
    </table>
    @if (($breakdown['unknown_cost_lines'] ?? 0) > 0)
        <p class="rounded-lg bg-warning-50 px-3 py-2 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
            {{ $breakdown['unknown_cost_lines'] }} producto(s) sin costo conocido quedaron por fuera de la liquidación.
        </p>
    @endif
    @if (($breakdown['shipping_charged'] ?? 0) > 0)
        <p class="text-xs text-gray-500">El cliente pagó {{ $cop($breakdown['shipping_charged']) }} de envío; costo de mensajería {{ $cop($breakdown['shipping_cost'] ?? 0) }}.</p>
    @endif
</div>
