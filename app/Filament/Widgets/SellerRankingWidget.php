<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\SalesAnalytics;
use App\Filament\Resources\Sellers\SellerResource;
use App\Filament\Widgets\Concerns\ReadsDashboardPeriod;
use Filament\Widgets\Widget;

/**
 * Ranking de vendedores del periodo: visitas que traen, pedidos, ventas y comisión (ADR-017).
 */
class SellerRankingWidget extends Widget
{
    use ReadsDashboardPeriod;

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 3];

    protected string $view = 'filament.widgets.seller-ranking';

    /** @return list<array{seller_id: int, name: string, code: ?string, visitors: int, orders: int, completed: int, revenue: int, commission_due: int, commission_paid: int}> */
    public function rows(): array
    {
        return array_slice(app(SalesAnalytics::class)->sellerRanking($this->period()), 0, 8);
    }

    public function sellersUrl(): ?string
    {
        return SellerResource::canViewAny() ? SellerResource::getUrl() : null;
    }

    public function money(int $value): string
    {
        return self::cop($value);
    }
}
