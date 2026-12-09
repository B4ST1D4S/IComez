<?php

namespace App\Http\Controllers\Store;

use App\Domain\Analytics\Period;
use App\Domain\Sellers\SellerDashboard;
use App\Domain\Sellers\SellerReferrals;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Spreadsheet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal del vendedor (ADR-017): su enlace para compartir, sus ventas, su lugar en el
 * ranking, sus comisiones y sus pedidos.
 */
class SellerPortalController extends Controller
{
    /** Periodos que puede elegir el vendedor. */
    private const PERIODS = ['this_month', 'last_month', '7d', '30d', '90d', 'year'];

    public function show(Request $request, SellerDashboard $dashboard, SellerReferrals $referrals): View
    {
        $seller = $this->seller($request);
        $key = in_array($request->query('periodo'), self::PERIODS, true) ? (string) $request->query('periodo') : 'this_month';
        $period = Period::fromKey($key);

        return view('store.seller-portal', [
            'user' => $seller,
            'periodKey' => $key,
            'periods' => array_intersect_key(Period::OPTIONS, array_flip(self::PERIODS)),
            'period' => $period,
            'overview' => $dashboard->overview($seller, $period),
            'orders' => $dashboard->orders($seller),
            'products' => $dashboard->productsToShare(),
            'referrals' => $referrals,
        ]);
    }

    public function export(Request $request, SellerDashboard $dashboard): StreamedResponse
    {
        $seller = $this->seller($request);

        $rows = (function () use ($dashboard, $seller) {
            foreach ($dashboard->orders($seller, 2000) as $order) {
                yield [
                    $order->code,
                    $order->placed_at->timezone('America/Bogota')->format('Y-m-d'),
                    SellerDashboard::customerFirstName($order),
                    $order->shipping_zone_name,
                    $order->status->getLabel(),
                    $order->subtotal - $order->discount_total,
                    $order->commission?->rate,
                    $order->commission?->amount,
                    $order->commission?->status->getLabel(),
                    $order->commission?->paid_at?->timezone('America/Bogota')->format('Y-m-d'),
                ];
            }
        })();

        return Spreadsheet::download('mis-ventas', ['Pedido', 'Fecha', 'Cliente', 'Zona', 'Estado', 'Productos', '% comisión', 'Comisión', 'Estado comisión', 'Pagada el'], $rows);
    }

    private function seller(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
