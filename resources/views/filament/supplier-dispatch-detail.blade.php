{{-- Detalle de una guía del proveedor (D-36): datos de entrega, cifras e historial. Costo y ganancia solo con permiso. --}}
@php
    /** @var \App\Models\SupplierDispatch $dispatch */
    $cop = fn (int $value) => \App\Filament\Support\Fields::cop($value);
    $rows = [
        ['Ciudad', $dispatch->city],
        ['Cliente', $dispatch->customer_name],
        ['Dirección / barrio', $dispatch->address.($dispatch->neighborhood ? ', '.$dispatch->neighborhood : '')],
        ['Celular', $dispatch->customer_phone],
        ['Notas', $dispatch->notes ?: 'Sin novedad'],
        ['Enviada por correo', $dispatch->email_sent_at?->timezone('America/Bogota')->format('d/m/Y g:i a') ?? 'No (sin correo del proveedor)'],
    ];
    $money = array_filter([
        ['Cobra al cliente', $dispatch->amount_to_collect],
        ['Envío que pagó el cliente', $dispatch->shipping_charged],
        $canSeeCosts ? ['Costo de los productos', $dispatch->products_cost] : null,
        ['Domicilio del proveedor ('.mb_strtolower($dispatch->deliveryFeeSourceLabel()).')', $dispatch->delivery_fee],
        ['Diferencia del envío (cliente − proveedor)', $dispatch->shippingDifference()],
        $canSeeCosts ? ['Ganancia (le transfiere a IComez)', $dispatch->profit()] : null,
    ]);
@endphp
<div style="display: grid; gap: 1rem; font-size: 0.875rem;">
    <table style="width: 100%;">
        @foreach ($rows as [$label, $value])
            <tr><td style="padding: 0.25rem 0.75rem 0.25rem 0; color: var(--gray-500); white-space: nowrap;">{{ $label }}</td><td>{{ $value }}</td></tr>
        @endforeach
        @if ($mapUrl = $dispatch->order->deliveryMapUrl())
            <tr><td style="padding: 0.25rem 0.75rem 0.25rem 0; color: var(--gray-500);">Ubicación</td><td><a href="{{ $mapUrl }}" target="_blank" rel="noopener" style="color: var(--primary-600); text-decoration: underline;">Ver en Google Maps</a></td></tr>
        @endif
        <tr>
            <td style="padding: 0.25rem 0.75rem 0.25rem 0; color: var(--gray-500); vertical-align: top;">Productos</td>
            <td>
                @foreach ($dispatch->items as $item)
                    <div>ID <strong>{{ $item['reference'] }}</strong> — {{ $item['name'] }} × {{ $item['quantity'] }}</div>
                @endforeach
            </td>
        </tr>
    </table>

    <table style="width: 100%; border-top: 1px solid color-mix(in oklab, var(--gray-500) 20%, transparent);">
        @foreach ($money as [$label, $value])
            <tr><td style="padding: 0.35rem 0;">{{ $label }}</td><td style="text-align: end; font-variant-numeric: tabular-nums; font-weight: 600; {{ (int) $value < 0 ? 'color: var(--danger-600);' : '' }}">{{ $cop((int) $value) }}</td></tr>
        @endforeach
        <tr><td style="padding: 0.35rem 0;">Pago del proveedor</td><td style="text-align: end; font-weight: 600;">{{ $dispatch->settled_at ? 'Pagado el '.$dispatch->settled_at->timezone('America/Bogota')->format('d/m/Y').($dispatch->settlement_reference ? ' · '.$dispatch->settlement_reference : '') : ($dispatch->awaitsSettlement() ? 'Pendiente' : '—') }}</td></tr>
    </table>

    <div>
        <p style="font-weight: 600; margin-bottom: 0.25rem;">Historial</p>
        @foreach (array_reverse($dispatch->history ?? []) as $entry)
            <div style="padding: 0.2rem 0; color: var(--gray-600);">
                {{ \Illuminate\Support\Carbon::parse($entry['at'])->timezone('America/Bogota')->format('d/m/Y g:i a') }} ·
                <strong>{{ \App\Enums\SupplierDispatchStatus::tryFrom($entry['to'])?->getLabel() ?? $entry['to'] }}</strong>
                · {{ $entry['by'] ?? '' }} ({{ $entry['via'] ?? '' }}){{ ($entry['note'] ?? null) ? ' — '.$entry['note'] : '' }}
            </div>
        @endforeach
    </div>

    <p style="color: var(--gray-500);">Enlace del proveedor: {{ app(\App\Domain\Orders\SupplierDispatches::class)->link($dispatch->supplier) }}</p>
</div>
