<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\SalesAnalytics;
use App\Filament\Widgets\Concerns\ReadsDashboardPeriod;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Cifras clave del periodo comparadas con el periodo anterior (ADR-017).
 */
class SalesStatsOverview extends StatsOverviewWidget
{
    use ReadsDashboardPeriod;

    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    protected function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 4];
    }

    protected function getStats(): array
    {
        $analytics = app(SalesAnalytics::class);
        $period = $this->period();
        $now = $analytics->summary($period);
        $before = $analytics->summary($period->previous());
        $daily = $analytics->daily($period);
        $user = auth()->user();

        $stats = [
            $this->stat('Ventas concretadas', self::cop($now['revenue']), $now['revenue'], $before['revenue'], "{$now['completed']} pedidos completados", $daily['revenue'])
                ->icon(Heroicon::OutlinedBanknotes),
            $this->stat('Pedidos recibidos', number_format($now['placed'], 0, ',', '.'), $now['placed'], $before['placed'], 'por '.self::cop($now['placed_value']).($now['cancelled'] > 0 ? " · {$now['cancelled']} cancelados" : ''), $daily['orders'])
                ->icon(Heroicon::OutlinedShoppingBag),
            // Cada entrada a la tienda cuenta; con un clic abre el detalle por vendedor y origen.
            $this->stat('Visitas a la tienda', number_format($now['visits'], 0, ',', '.'), $now['visits'], $before['visits'], number_format($now['visitors'], 0, ',', '.').' visitantes · '.number_format($now['page_views'], 0, ',', '.').' páginas vistas', $daily['visits'])
                ->icon(Heroicon::OutlinedEye)
                ->extraAttributes([
                    'class' => 'icz-stat-detail',
                    'role' => 'button',
                    'tabindex' => '0',
                    'title' => 'Ver el detalle de las visitas',
                    'x-on:click' => "\$dispatch('open-visits-detail')",
                    'x-on:keydown.enter' => "\$dispatch('open-visits-detail')",
                ]),
            Stat::make('Conversión', $now['conversion'] !== null ? str_replace('.', ',', $now['conversion']).' %' : '—')
                ->description('pedidos web por cada 100 visitantes')
                ->icon(Heroicon::OutlinedCursorArrowRays),
            $this->stat('Ticket promedio', self::cop($now['average_ticket']), $now['average_ticket'], $before['average_ticket'], 'por venta concretada')
                ->icon(Heroicon::OutlinedReceiptPercent),
            Stat::make('Clientes', number_format($now['customers'], 0, ',', '.'))
                ->description("+{$now['new_customers']} nuevos en el periodo")->descriptionIcon(Heroicon::OutlinedUserPlus)->color('success')
                ->icon(Heroicon::OutlinedUsers),
        ];

        if ($user?->can('offers.view_costs')) {
            $stats[] = $this->stat('Utilidad bruta', self::cop($now['gross_profit']), $now['gross_profit'], $before['gross_profit'], 'precio sin IVA − costo, antes de gastos')
                ->icon(Heroicon::OutlinedArrowTrendingUp);
        }

        if ($user?->can('commissions.manage')) {
            $stats[] = Stat::make('Comisiones por pagar', self::cop($now['commissions_due']))
                ->description('pedidos completados de vendedores')->color($now['commissions_due'] > 0 ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedUserGroup);
        }

        return $stats;
    }

    /** @param list<int> $chart */
    private function stat(string $label, string $value, int $current, int $previous, string $detail, array $chart = []): Stat
    {
        $change = SalesAnalytics::change($current, $previous);
        $stat = Stat::make($label, $value)->chart(array_map(floatval(...), $chart));

        if ($change === null) {
            return $stat->description($detail)->color('gray');
        }

        $up = ! str_starts_with($change, '-');

        return $stat
            ->description(($up ? '+' : '').str_replace('.', ',', $change).' % vs. periodo anterior · '.$detail)
            ->descriptionIcon($up ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->color($up ? 'success' : 'danger');
    }
}
