<?php

namespace App\Domain\Analytics;

use App\Enums\CommissionStatus;
use App\Enums\OrderStatus;
use App\Enums\SalesChannel;
use App\Support\CurrentOrganization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Estadísticas de ventas, visitas, clientes, productos y vendedores (ADR-017).
 * - Venta concretada = pedido «Completado» (entregado y pagado), por su fecha de cierre.
 * - Pedido recibido = cualquier pedido creado en el periodo, menos los cancelados.
 * - Visita = cada entrada a la tienda (tras 30 minutos sin actividad, la siguiente es otra).
 * - Visitante = visitante único por día (la huella anónima cambia cada día).
 * La utilidad bruta (precio sin IVA − costo) solo se muestra con offers.view_costs.
 */
class SalesAnalytics
{
    /**
     * @return array{revenue: int, completed: int, placed: int, placed_value: int, average_ticket: int, cancelled: int, visits: int, visitors: int, page_views: int, conversion: ?string, new_customers: int, customers: int, gross_profit: int, commissions_due: int}
     */
    public function summary(Period $period, ?int $sellerId = null): array
    {
        $completed = $this->orders($sellerId)
            ->where('status', OrderStatus::Completed->value)
            ->whereBetween('completed_at', [$period->utcFrom(), $period->utcTo()]);

        $placed = $this->orders($sellerId)->whereBetween('placed_at', [$period->utcFrom(), $period->utcTo()]);

        $revenue = (int) (clone $completed)->sum('total');
        $completedCount = (int) (clone $completed)->count();
        $placedCount = (int) (clone $placed)->where('status', '!=', OrderStatus::Cancelled->value)->count();
        $visits = $this->visits($period, $sellerId);
        $visitors = (int) (clone $visits)->count(DB::raw('distinct (visited_on, visitor_hash)'));
        $webOrders = (int) (clone $placed)->where('status', '!=', OrderStatus::Cancelled->value)->where('channel', SalesChannel::Web->value)->count();

        $grossProfit = (int) DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.organization_id', $this->organizationId())
            ->when($sellerId !== null, fn (Builder $query) => $query->where('orders.seller_id', $sellerId))
            ->where('orders.status', OrderStatus::Completed->value)
            ->whereBetween('orders.completed_at', [$period->utcFrom(), $period->utcTo()])
            ->whereNotNull('order_items.unit_cost')
            ->sum(DB::raw('order_items.line_total - order_items.tax_amount - order_items.unit_cost * order_items.quantity'));

        return [
            'revenue' => $revenue,
            'completed' => $completedCount,
            'placed' => $placedCount,
            'placed_value' => (int) (clone $placed)->where('status', '!=', OrderStatus::Cancelled->value)->sum('total'),
            'average_ticket' => $completedCount > 0 ? intdiv($revenue, $completedCount) : 0,
            'cancelled' => (int) (clone $placed)->where('status', OrderStatus::Cancelled->value)->count(),
            'visits' => (int) $this->entries($period, $sellerId)->count(),
            'visitors' => $visitors,
            'page_views' => (int) $this->entries($period, $sellerId)->sum('pages'),
            'conversion' => $visitors > 0 ? bcdiv(bcmul((string) $webOrders, '100', 4), (string) $visitors, 1) : null,
            'new_customers' => (int) DB::table('customers')->where('organization_id', $this->organizationId())
                ->whereBetween('created_at', [$period->utcFrom(), $period->utcTo()])->count(),
            'customers' => (int) DB::table('customers')->where('organization_id', $this->organizationId())->count(),
            'gross_profit' => $grossProfit,
            'commissions_due' => (int) DB::table('seller_commissions')->where('organization_id', $this->organizationId())
                ->when($sellerId !== null, fn (Builder $query) => $query->where('seller_id', $sellerId))
                ->where('status', CommissionStatus::Earned->value)->sum('amount'),
        ];
    }

    /**
     * Serie diaria: ventas concretadas ($), pedidos recibidos, visitas y visitantes.
     *
     * @return array{dates: list<string>, revenue: list<int>, orders: list<int>, visits: list<int>, visitors: list<int>}
     */
    public function daily(Period $period, ?int $sellerId = null): array
    {
        $day = fn (string $column) => 'cast('.Period::local($column).' as date)';

        $revenue = $this->orders($sellerId)
            ->where('status', OrderStatus::Completed->value)
            ->whereBetween('completed_at', [$period->utcFrom(), $period->utcTo()])
            ->selectRaw($day('completed_at').' as day, sum(total) as value')
            ->groupBy('day')->pluck('value', 'day');

        $orders = $this->orders($sellerId)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('placed_at', [$period->utcFrom(), $period->utcTo()])
            ->selectRaw($day('placed_at').' as day, count(*) as value')
            ->groupBy('day')->pluck('value', 'day');

        $visitors = $this->visits($period, $sellerId)
            ->selectRaw('visited_on as day, count(distinct visitor_hash) as value')
            ->groupBy('visited_on')->pluck('value', 'day');

        $visits = $this->entries($period, $sellerId)
            ->selectRaw('visited_on as day, count(*) as value')
            ->groupBy('visited_on')->pluck('value', 'day');

        $dates = $period->dates();

        return [
            'dates' => $dates,
            'revenue' => array_map(fn (string $date) => (int) ($revenue[$date] ?? 0), $dates),
            'orders' => array_map(fn (string $date) => (int) ($orders[$date] ?? 0), $dates),
            'visits' => array_map(fn (string $date) => (int) ($visits[$date] ?? 0), $dates),
            'visitors' => array_map(fn (string $date) => (int) ($visitors[$date] ?? 0), $dates),
        ];
    }

    /**
     * Productos más vendidos (pedidos no cancelados del periodo) con sus visitas.
     *
     * @return list<array{product_id: int, name: string, code: ?string, units: int, revenue: int, orders: int, visitors: int, profit: int}>
     */
    public function topProducts(Period $period, int $limit = 10, ?int $sellerId = null): array
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.organization_id', $this->organizationId())
            ->when($sellerId !== null, fn (Builder $query) => $query->where('orders.seller_id', $sellerId))
            ->whereNotIn('orders.status', [OrderStatus::Cancelled->value, OrderStatus::Draft->value])
            ->whereBetween('orders.placed_at', [$period->utcFrom(), $period->utcTo()])
            ->whereNotNull('order_items.product_id')
            ->groupBy('order_items.product_id', 'products.name', 'products.code')
            ->selectRaw('order_items.product_id, coalesce(products.name, max(order_items.product_name)) as name, products.code,
                sum(order_items.quantity) as units, sum(order_items.line_total) as revenue, count(distinct orders.id) as orders,
                sum(case when order_items.unit_cost is null then 0 else order_items.line_total - order_items.tax_amount - order_items.unit_cost * order_items.quantity end) as profit')
            ->orderByDesc('units')->orderByDesc('revenue')
            ->limit($limit)
            ->get();

        $visitors = DB::table('store_visits')
            ->where('organization_id', $this->organizationId())
            ->whereIn('product_id', $rows->pluck('product_id'))
            ->whereBetween('visited_on', [$period->from->toDateString(), $period->to->subDay()->toDateString()])
            ->selectRaw('product_id, count(*) as value')
            ->groupBy('product_id')
            ->pluck('value', 'product_id');

        return $rows->map(fn (object $row) => [
            'product_id' => (int) $row->product_id,
            'name' => (string) $row->name,
            'code' => $row->code,
            'units' => (int) $row->units,
            'revenue' => (int) $row->revenue,
            'orders' => (int) $row->orders,
            'visitors' => (int) ($visitors[$row->product_id] ?? 0),
            'profit' => (int) $row->profit,
        ])->values()->all();
    }

    /**
     * Productos más vistos que no se vendieron en el periodo (oportunidades).
     *
     * @return list<array{product_id: int, name: string, visitors: int}>
     */
    public function viewedWithoutSales(Period $period, int $minimumVisitors = 15, int $limit = 5): array
    {
        $sold = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.organization_id', $this->organizationId())
            ->whereBetween('orders.placed_at', [$period->utcFrom(), $period->utcTo()])
            ->whereNotNull('order_items.product_id')
            ->select('order_items.product_id');

        return DB::table('store_visits')
            ->join('products', 'products.id', '=', 'store_visits.product_id')
            ->where('store_visits.organization_id', $this->organizationId())
            ->whereBetween('store_visits.visited_on', [$period->from->toDateString(), $period->to->subDay()->toDateString()])
            ->whereNotIn('store_visits.product_id', $sold)
            ->groupBy('store_visits.product_id', 'products.name')
            ->havingRaw('count(*) >= ?', [$minimumVisitors])
            ->selectRaw('store_visits.product_id, products.name, count(*) as visitors')
            ->orderByDesc('visitors')
            ->limit($limit)
            ->get()
            ->map(fn (object $row) => ['product_id' => (int) $row->product_id, 'name' => (string) $row->name, 'visitors' => (int) $row->visitors])
            ->all();
    }

    /**
     * Ranking de vendedores del periodo.
     *
     * @return list<array{seller_id: int, name: string, code: ?string, visitors: int, orders: int, completed: int, revenue: int, commission_due: int, commission_paid: int}>
     */
    public function sellerRanking(Period $period): array
    {
        $organizationId = $this->organizationId();

        $sellers = DB::table('users')
            ->join('model_has_roles', fn ($join) => $join->on('model_has_roles.model_id', '=', 'users.id')->where('model_has_roles.model_type', 'App\\Models\\User'))
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'seller')
            ->where('users.organization_id', $organizationId)
            ->get(['users.id', 'users.name', 'users.referral_code']);

        $orders = $this->orders(null)
            ->whereNotNull('seller_id')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('placed_at', [$period->utcFrom(), $period->utcTo()])
            ->selectRaw('seller_id, count(*) as value')->groupBy('seller_id')->pluck('value', 'seller_id');

        $completed = $this->orders(null)
            ->whereNotNull('seller_id')
            ->where('status', OrderStatus::Completed->value)
            ->whereBetween('completed_at', [$period->utcFrom(), $period->utcTo()])
            ->selectRaw('seller_id, count(*) as orders, sum(total) as revenue')->groupBy('seller_id')->get()->keyBy('seller_id');

        $visitors = $this->visits($period, null)->whereNotNull('seller_id')
            ->selectRaw('seller_id, count(distinct (visited_on, visitor_hash)) as value')->groupBy('seller_id')->pluck('value', 'seller_id');

        $commissions = DB::table('seller_commissions')->where('organization_id', $organizationId)
            ->selectRaw("seller_id, sum(case when status = 'earned' then amount else 0 end) as due, sum(case when status = 'paid' then amount else 0 end) as paid")
            ->groupBy('seller_id')->get()->keyBy('seller_id');

        return $sellers->map(fn (object $seller) => [
            'seller_id' => (int) $seller->id,
            'name' => (string) $seller->name,
            'code' => $seller->referral_code,
            'visitors' => (int) ($visitors[$seller->id] ?? 0),
            'orders' => (int) ($orders[$seller->id] ?? 0),
            'completed' => (int) ($completed[$seller->id]->orders ?? 0),
            'revenue' => (int) ($completed[$seller->id]->revenue ?? 0),
            'commission_due' => (int) ($commissions[$seller->id]->due ?? 0),
            'commission_paid' => (int) ($commissions[$seller->id]->paid ?? 0),
        ])->sortByDesc(fn (array $row) => [$row['revenue'], $row['orders'], $row['visitors']])->values()->all();
    }

    /**
     * Detalle de las visitas del periodo: de qué vendedor u origen llegan, desde qué
     * dispositivo, por qué página entran y a qué hora hay más movimiento.
     *
     * @return array{visits: int, visitors: int, pages: int, pages_per_visit: string, from_sellers: int, sellers: list<array{name: string, code: ?string, visits: int, visitors: int, orders: int}>, sources: list<array{label: string, visits: int}>, mobile: int, desktop: int, landings: list<array{label: string, visits: int}>, peak_hour: ?int}
     */
    public function visitBreakdown(Period $period): array
    {
        $entries = $this->entries($period, null);
        $visits = (int) (clone $entries)->count();
        $pages = (int) (clone $entries)->sum('pages');

        $bySeller = (clone $entries)->whereNotNull('seller_id')
            ->selectRaw('seller_id, count(*) as visits, count(distinct (visited_on, visitor_hash)) as visitors')
            ->groupBy('seller_id')->get()->keyBy('seller_id');

        $orders = $this->orders(null)->whereIn('seller_id', $bySeller->keys()->all())
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('placed_at', [$period->utcFrom(), $period->utcTo()])
            ->selectRaw('seller_id, count(*) as value')->groupBy('seller_id')->pluck('value', 'seller_id');

        $sellers = DB::table('users')->whereIn('id', $bySeller->keys()->all())->get(['id', 'name', 'referral_code'])
            ->map(fn (object $seller) => [
                'name' => (string) $seller->name,
                'code' => $seller->referral_code,
                'visits' => (int) $bySeller[$seller->id]->visits,
                'visitors' => (int) $bySeller[$seller->id]->visitors,
                'orders' => (int) ($orders[$seller->id] ?? 0),
            ])->sortByDesc('visits')->values()->all();

        $sources = [];

        foreach ((clone $entries)->whereNull('seller_id')->selectRaw('source, count(*) as value')->groupBy('source')->get() as $row) {
            $label = self::sourceLabel($row->source);
            $sources[$label] = ($sources[$label] ?? 0) + (int) $row->value;
        }

        arsort($sources);

        $mobile = (int) (clone $entries)->where('is_mobile', true)->count();

        $landings = [];

        foreach ((clone $entries)->selectRaw('landing_path, count(*) as value')->groupBy('landing_path')->get() as $row) {
            $label = self::landingLabel((string) $row->landing_path);
            $landings[$label] = ($landings[$label] ?? 0) + (int) $row->value;
        }

        arsort($landings);

        $hour = (clone $entries)->selectRaw('extract(hour from '.Period::local('started_at').') as hour, count(*) as value')
            ->groupBy('hour')->orderByDesc('value')->first();

        return [
            'visits' => $visits,
            'visitors' => (int) (clone $entries)->count(DB::raw('distinct (visited_on, visitor_hash)')),
            'pages' => $pages,
            'pages_per_visit' => $visits > 0 ? bcdiv((string) $pages, (string) $visits, 1) : '0.0',
            'from_sellers' => (int) $bySeller->sum('visits'),
            'sellers' => $sellers,
            'sources' => array_map(fn (string $label, int $count) => ['label' => $label, 'visits' => $count], array_keys($sources), $sources),
            'mobile' => $mobile,
            'desktop' => $visits - $mobile,
            'landings' => array_slice(array_map(fn (string $label, int $count) => ['label' => $label, 'visits' => $count], array_keys($landings), $landings), 0, 6),
            'peak_hour' => $hour !== null ? (int) $hour->hour : null,
        ];
    }

    /** Nombre amable del origen: dominio o utm_source agrupado en las redes conocidas. */
    public static function sourceLabel(?string $source): string
    {
        $value = strtolower(trim((string) $source));

        return match (true) {
            $value === '' => 'Directo (escribieron la dirección o enlace guardado)',
            str_contains($value, 'whatsapp') || str_contains($value, 'wa.me') => 'WhatsApp',
            str_contains($value, 'instagram') => 'Instagram',
            str_contains($value, 'facebook') || str_contains($value, 'fb.') || $value === 'fb' => 'Facebook',
            str_contains($value, 'tiktok') => 'TikTok',
            str_contains($value, 'google') => 'Google',
            str_contains($value, 'bing') || str_contains($value, 'yahoo') => 'Otros buscadores',
            default => $value,
        };
    }

    /** Tipo de página por la que entraron. */
    public static function landingLabel(string $path): string
    {
        return match (true) {
            $path === '/' => 'Inicio',
            str_starts_with($path, '/producto/') => 'Página de un producto',
            default => $path,
        };
    }

    /**
     * Pedidos no cancelados por canal de venta.
     *
     * @return array<string, int> etiqueta del canal => pedidos
     */
    public function channels(Period $period): array
    {
        return $this->orders(null)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('placed_at', [$period->utcFrom(), $period->utcTo()])
            ->selectRaw('channel, count(*) as value')->groupBy('channel')->orderByDesc('value')
            ->pluck('value', 'channel')
            ->mapWithKeys(fn ($value, $channel) => [SalesChannel::tryFrom((string) $channel)?->getLabel() ?? (string) $channel => (int) $value])
            ->all();
    }

    /**
     * Día de la semana y hora con más pedidos del periodo (para programar promociones).
     *
     * @return array{weekday: ?string, hour: ?int}
     */
    public function peakMoments(Period $period): array
    {
        $base = $this->orders(null)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('placed_at', [$period->utcFrom(), $period->utcTo()]);

        $weekday = (clone $base)->selectRaw('extract(isodow from '.Period::local('placed_at').') as day, count(*) as value')
            ->groupBy('day')->orderByDesc('value')->first();
        $hour = (clone $base)->selectRaw('extract(hour from '.Period::local('placed_at').') as hour, count(*) as value')
            ->groupBy('hour')->orderByDesc('value')->first();

        $names = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

        return [
            'weekday' => $weekday !== null ? $names[(int) $weekday->day] : null,
            'hour' => $hour !== null ? (int) $hour->hour : null,
        ];
    }

    /** Variación porcentual con un decimal, o null si no hay base de comparación. */
    public static function change(int|float $current, int|float $previous): ?string
    {
        if ($previous == 0) {
            return null;
        }

        return bcdiv(bcmul((string) ($current - $previous), '100', 4), (string) $previous, 1);
    }

    private function orders(?int $sellerId): Builder
    {
        return DB::table('orders')
            ->where('organization_id', $this->organizationId())
            ->when($sellerId !== null, fn (Builder $query) => $query->where('seller_id', $sellerId));
    }

    private function visits(Period $period, ?int $sellerId): Builder
    {
        return DB::table('store_visits')
            ->where('organization_id', $this->organizationId())
            ->when($sellerId !== null, fn (Builder $query) => $query->where('seller_id', $sellerId))
            ->whereBetween('visited_on', [$period->from->toDateString(), $period->to->subDay()->toDateString()]);
    }

    private function entries(Period $period, ?int $sellerId): Builder
    {
        return DB::table('store_entries')
            ->where('organization_id', $this->organizationId())
            ->when($sellerId !== null, fn (Builder $query) => $query->where('seller_id', $sellerId))
            ->whereBetween('visited_on', [$period->from->toDateString(), $period->to->subDay()->toDateString()]);
    }

    private function organizationId(): int
    {
        return app(CurrentOrganization::class)->getOrFail()->id;
    }
}
