@php($rows = $this->rows())
@php($medals = ['🥇', '🥈', '🥉'])
{{-- Ranking de vendedores (ADR-017). --}}
<x-filament-widgets::widget>
    @include('filament.widgets.partials.table-styles')
    <x-filament::section heading="Ranking de vendedores" description="Ventas concretadas y visitas que trajo cada enlace">
        @if ($url = $this->sellersUrl())
            <x-slot name="afterHeader">
                <x-filament::link :href="$url" icon="heroicon-m-arrow-right" icon-position="after" size="sm">Vendedores</x-filament::link>
            </x-slot>
        @endif

        @if ($rows === [])
            <p class="icz-empty">Aún no hay vendedores. Aprueba solicitudes en «Solicitudes de vendedores» y cada uno tendrá su enlace.</p>
        @else
            <div class="icz-scroll"><table class="icz-table">
                <thead>
                    <tr>
                        <th>Vendedor</th>
                        <th class="icz-end">Visitas</th>
                        <th class="icz-end">Pedidos</th>
                        <th class="icz-end">Ventas</th>
                        <th class="icz-end">Por pagar</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $index => $row)
                        <tr>
                            <td>
                                <div class="icz-rank">
                                    <span class="icz-rank-n">{{ $row['revenue'] > 0 ? ($medals[$index] ?? $index + 1) : $index + 1 }}</span>
                                    <div style="min-width:0">
                                        <p class="icz-name">{{ $row['name'] }}</p>
                                        <p class="icz-muted" style="font-size:.75rem">{{ $row['code'] ?? 'sin enlace aún' }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="icz-end">{{ number_format($row['visitors'], 0, ',', '.') }}</td>
                            <td class="icz-end">{{ $row['orders'] }}</td>
                            <td class="icz-end icz-strong">{{ $this->money($row['revenue']) }}</td>
                            <td class="icz-end">{{ $row['commission_due'] > 0 ? $this->money($row['commission_due']) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
