@php($rows = $this->rows())
@php($maxUnits = max([1, ...array_column($rows, 'units')]))
{{-- Productos más vendidos (ADR-017): barra de unidades, ventas y conversión visita → pedido. --}}
<x-filament-widgets::widget>
    @include('filament.widgets.partials.table-styles')
    <x-filament::section heading="Productos más vendidos" description="Pedidos no cancelados del periodo">
        @if ($rows === [])
            <p class="icz-empty">Aún no hay ventas en este periodo.</p>
        @else
            <div class="icz-scroll"><table class="icz-table">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th class="icz-end">Unid.</th>
                        <th class="icz-end">Ventas</th>
                        <th class="icz-end" title="Pedidos por cada 100 visitas del producto">Conv.</th>
                        @if ($this->canSeeCosts())
                            <th class="icz-end">Utilidad</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $index => $row)
                        <tr>
                            <td>
                                <div class="icz-rank">
                                    <span class="icz-rank-n">{{ $index + 1 }}</span>
                                    <div style="min-width:0;flex:1">
                                        <p class="icz-name">{{ $row['name'] }}</p>
                                        <div class="icz-bar"><span style="width: {{ round($row['units'] * 100 / $maxUnits) }}%"></span></div>
                                    </div>
                                </div>
                            </td>
                            <td class="icz-end icz-strong">{{ $row['units'] }}</td>
                            <td class="icz-end">{{ $this->money($row['revenue']) }}</td>
                            <td class="icz-end icz-muted">{{ $row['visitors'] > 0 ? round($row['orders'] * 100 / $row['visitors'], 1).' %' : '—' }}</td>
                            @if ($this->canSeeCosts())
                                <td class="icz-end">{{ $this->money($row['profit']) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
