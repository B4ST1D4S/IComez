<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\SalesAnalytics;
use App\Filament\Widgets\Concerns\ReadsDashboardPeriod;
use Filament\Widgets\Widget;

/**
 * Productos más vendidos del periodo con sus visitas y conversión (ADR-017).
 */
class TopProductsWidget extends Widget
{
    use ReadsDashboardPeriod;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 3];

    protected string $view = 'filament.widgets.top-products';

    /** @return list<array{product_id: int, name: string, code: ?string, units: int, revenue: int, orders: int, visitors: int, profit: int}> */
    public function rows(): array
    {
        return app(SalesAnalytics::class)->topProducts($this->period(), 8);
    }

    public function canSeeCosts(): bool
    {
        return auth()->user()?->can('offers.view_costs') ?? false;
    }

    public function money(int $value): string
    {
        return self::cop($value);
    }
}
