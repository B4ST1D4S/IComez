<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\SalesAnalytics;
use App\Filament\Widgets\Concerns\ReadsDashboardPeriod;
use Filament\Widgets\ChartWidget;

/**
 * Pedidos por canal de venta: web, WhatsApp, redes, venta directa (ADR-017).
 */
class SalesChannelsChart extends ChartWidget
{
    use ReadsDashboardPeriod;

    protected static ?int $sort = 4;

    protected ?string $heading = 'Pedidos por canal';

    protected ?string $maxHeight = '240px';

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 2];

    protected ?string $pollingInterval = null;

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $channels = app(SalesAnalytics::class)->channels($this->period());

        return [
            'labels' => array_keys($channels),
            'datasets' => [[
                'label' => 'Pedidos',
                'data' => array_values($channels),
                'backgroundColor' => ['#c9622a', '#25d366', '#3b82f6', '#a855f7', '#f59e0b', '#14b8a6', '#64748b', '#ef4444'],
                'borderWidth' => 0,
            ]],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'cutout' => '68%',
            'plugins' => ['legend' => ['position' => 'bottom', 'labels' => ['usePointStyle' => true, 'boxWidth' => 8]]],
            'scales' => ['x' => ['display' => false], 'y' => ['display' => false]],
        ];
    }
}
