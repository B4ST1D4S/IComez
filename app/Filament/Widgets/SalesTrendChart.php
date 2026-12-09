<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\SalesAnalytics;
use App\Filament\Widgets\Concerns\ReadsDashboardPeriod;
use Carbon\CarbonImmutable;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Ventas concretadas por día frente a visitantes y pedidos (ADR-017).
 */
class SalesTrendChart extends ChartWidget
{
    use ReadsDashboardPeriod;

    protected static ?int $sort = 3;

    protected ?string $heading = 'Ventas, pedidos y visitas por día';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 4];

    protected ?string $pollingInterval = null;

    public function getDescription(): ?string
    {
        return $this->period()->label;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $daily = app(SalesAnalytics::class)->daily($this->period());

        return [
            'labels' => array_map(fn (string $date) => CarbonImmutable::parse($date)->locale('es')->isoFormat('D MMM'), $daily['dates']),
            'datasets' => [
                ['type' => 'line', 'label' => 'Ventas concretadas ($)', 'data' => $daily['revenue'], 'yAxisID' => 'money', 'tension' => 0.35, 'fill' => false, 'pointRadius' => 2],
                ['label' => 'Pedidos', 'data' => $daily['orders'], 'yAxisID' => 'count', 'borderRadius' => 6],
                ['type' => 'line', 'label' => 'Visitantes', 'data' => $daily['visitors'], 'yAxisID' => 'count', 'borderDash' => [4, 4], 'tension' => 0.35, 'pointRadius' => 0],
            ],
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
                scales: {
                    money: { position: 'left', beginAtZero: true, ticks: { callback: (value) => '$' + Intl.NumberFormat('es-CO', { notation: 'compact' }).format(value) } },
                    count: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: { precision: 0 } },
                    x: { grid: { display: false } },
                },
            }
        JS);
    }
}
