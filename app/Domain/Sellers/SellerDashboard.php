<?php

namespace App\Domain\Sellers;

use App\Domain\Analytics\Period;
use App\Domain\Analytics\SalesAnalytics;
use App\Enums\CommissionBasis;
use App\Enums\CommissionStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerCommission;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Datos del portal del vendedor (ADR-017): su enlace, cómo va en el periodo, su lugar en
 * el ranking, sus comisiones y sus pedidos. Del cliente solo se muestra el primer nombre
 * y la zona (Ley 1581): el vendedor no ve celulares ni direcciones.
 */
class SellerDashboard
{
    public function __construct(private SalesAnalytics $analytics, private SellerReferrals $referrals, private SellerCommissions $sellerCommissions) {}

    /**
     * @return array{link: string, code: string, rate: ?string, basis: CommissionBasis, summary: array<string, mixed>, daily: array<string, list<int|string>>, ranking: ?array{position: int, of: int}, commissions: array{due: int, paid: int, pending: int}, top_products: list<array<string, mixed>>}
     */
    public function overview(User $seller, Period $period): array
    {
        $ranking = collect($this->analytics->sellerRanking($period))->filter(fn (array $row) => $row['revenue'] > 0 || $row['orders'] > 0)->values();
        $position = $ranking->search(fn (array $row) => $row['seller_id'] === $seller->id);

        $commissions = SellerCommission::query()->with(['order', 'seller'])->where('seller_id', $seller->id)->get();
        $rate = $this->referrals->rateFor($seller);

        return [
            'link' => $this->referrals->link($seller),
            'code' => $this->referrals->ensureCode($seller),
            'rate' => $rate,
            'basis' => $seller->organization->commission_basis ?? CommissionBasis::Sale,
            'summary' => $this->analytics->summary($period, $seller->id),
            'daily' => $this->analytics->daily($period, $seller->id),
            'ranking' => $position === false ? null : ['position' => $position + 1, 'of' => $ranking->count()],
            'commissions' => [
                'due' => (int) $commissions->where('status', CommissionStatus::Earned)->sum('amount'),
                'paid' => (int) $commissions->where('status', CommissionStatus::Paid)->sum('amount'),
                'pending' => (int) $commissions->where('status', CommissionStatus::Pending)
                    ->sum(fn (SellerCommission $commission) => $this->sellerCommissions->estimate($commission)['amount']),
            ],
            'top_products' => $this->analytics->topProducts($period, 5, $seller->id),
        ];
    }

    /**
     * Pedidos del vendedor (los más recientes primero).
     *
     * @return Collection<int, Order>
     */
    public function orders(User $seller, int $limit = 30): Collection
    {
        return Order::query()
            ->with('commission')
            ->withCount('items')
            ->where('seller_id', $seller->id)
            ->latest('placed_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Productos para compartir hoy: destacados y recién publicados de la tienda.
     *
     * @return Collection<int, Product>
     */
    public function productsToShare(int $limit = 12): Collection
    {
        return Product::query()
            ->visibleInStore()
            ->with(['images', 'variants'])
            ->orderByDesc('is_featured')
            ->latest('published_at')
            ->limit($limit)
            ->get();
    }

    /** Primer nombre del cliente (lo único que ve el vendedor). */
    public static function customerFirstName(Order $order): string
    {
        return (string) str($order->customer_name)->before(' ')->title();
    }
}
