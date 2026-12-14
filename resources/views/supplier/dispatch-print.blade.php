{{-- Guía imprimible del proveedor (D-40): sin costos ni ganancia. Se imprime en carta o media carta. --}}
@php
    /** @var \App\Models\SupplierDispatch $dispatch */
    $cop = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
    $phone = fn (?string $number): string => $number && str_starts_with($number, '57') && strlen($number) === 12 ? substr($number, 2) : (string) $number;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Guía {{ $dispatch->code }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #111; background: #f4f4f5; }
        .sheet { max-width: 720px; margin: 24px auto; background: #fff; border: 2px solid #111; border-radius: 12px; padding: 24px; }
        .row { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; }
        .muted { color: #555; font-size: 13px; }
        .code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 20px; font-weight: 700; }
        h1 { margin: 4px 0 0; font-size: 26px; }
        dl { display: grid; grid-template-columns: 180px 1fr; gap: 8px 16px; margin: 20px 0; font-size: 15px; }
        dt { font-weight: 700; text-transform: uppercase; font-size: 12px; letter-spacing: .04em; color: #444; padding-top: 2px; }
        dd { margin: 0; }
        table { width: 100%; border-collapse: collapse; font-size: 15px; }
        th, td { border-bottom: 1px solid #ddd; padding: 8px 4px; text-align: left; }
        th { font-size: 12px; text-transform: uppercase; color: #444; }
        .collect { margin-top: 20px; border: 2px dashed #111; border-radius: 10px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; }
        .collect strong { font-size: 30px; }
        .sign { margin-top: 36px; display: grid; grid-template-columns: 1fr 1fr; gap: 32px; font-size: 13px; }
        .sign div { border-top: 1px solid #111; padding-top: 6px; }
        .actions { max-width: 720px; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .actions button { font: inherit; padding: 10px 18px; border-radius: 10px; border: 0; background: #6d28d9; color: #fff; font-weight: 600; cursor: pointer; }
        @media print {
            body { background: #fff; }
            .actions { display: none; }
            .sheet { margin: 0; border-radius: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="actions"><button type="button" onclick="window.print()">Imprimir</button></div>
    <main class="sheet">
        <div class="row">
            <div>
                <div class="code">{{ $dispatch->code }}</div>
                <div class="muted">Pedido {{ $dispatch->order->code }} · {{ $dispatch->payment_method->getLabel() }} · {{ $dispatch->created_at?->timezone('America/Bogota')->format('d/m/Y g:i a') }}</div>
            </div>
            <div style="text-align: end;">
                <div style="font-weight: 700;">{{ $dispatch->company_name }}</div>
                <div class="muted">{{ $phone($dispatch->company_phone) }}</div>
            </div>
        </div>

        <h1>{{ $dispatch->customer_name }}</h1>

        <dl>
            <dt>Ciudad</dt><dd>{{ $dispatch->city }}</dd>
            <dt>Dirección / barrio</dt><dd>{{ $dispatch->address }}{{ $dispatch->neighborhood ? ', '.$dispatch->neighborhood : '' }}</dd>
            <dt>Número del cliente</dt><dd style="font-size: 18px; font-weight: 700;">{{ $phone($dispatch->customer_phone) }}</dd>
            @if ($mapUrl = $dispatch->order->deliveryMapUrl())
                <dt>Ubicación</dt><dd>{{ $mapUrl }}</dd>
            @endif
            <dt>Notas / novedades</dt><dd>{{ $dispatch->last_note ?: ($dispatch->notes ?: 'Sin novedad') }}</dd>
        </dl>

        <table>
            <thead><tr><th>ID del producto</th><th>Producto</th><th style="text-align: end;">Cantidad</th></tr></thead>
            <tbody>
                @foreach ($dispatch->items as $item)
                    <tr><td style="font-family: ui-monospace, monospace; font-weight: 700;">{{ $item['reference'] }}</td><td>{{ $item['name'] }}</td><td style="text-align: end;">{{ $item['quantity'] }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <div class="collect">
            <span>VALOR A COBRAR<br><span class="muted">Productos {{ $cop($dispatch->amount_to_collect - $dispatch->shipping_charged) }} + envío {{ $cop($dispatch->shipping_charged) }}</span></span>
            <strong>{{ $cop($dispatch->amount_to_collect) }}</strong>
        </div>

        <div class="sign">
            <div>Recibí conforme (nombre y cédula)</div>
            <div>Mensajero · fecha y hora</div>
        </div>
    </main>
</body>
</html>
