<?php

namespace App\Http\Controllers\Store;

use App\Domain\Sales\BuyerProfile;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\Storefront;
use App\Support\WhatsApp;
use Illuminate\Contracts\View\View;

/**
 * Seguimiento público del pedido con enlace secreto (sin cuenta, ADR-007).
 * El token es la única credencial; no se muestran costos ni datos internos.
 */
class TrackingController extends Controller
{
    public function __invoke(string $token, Storefront $storefront, BuyerProfile $profile): View
    {
        abort_unless(strlen($token) === 48 && ctype_alnum($token), 404);

        /** @var Order $order */
        $order = Order::query()->where('tracking_token', $token)->with(['items.product.images', 'items.product.defaultVariant.offers.catalogSourceItem', 'statusChanges'])->firstOrFail();

        // Quien tiene el enlace puede seguir sumando productos mientras no se confirme (ADR-013).
        $canAddMore = $order->acceptsCustomerAdditions() && ! (auth()->user()?->isStaff() ?? false);

        if ($canAddMore) {
            $profile->setOpenOrder($order->tracking_token);
        }

        // Quien abre su enlace lo ve luego en el rayo mientras siga en curso. El personal abre
        // enlaces de clientes desde el panel: esos no se guardan en su dispositivo.
        if (! (auth()->user()?->isStaff() ?? false)) {
            $profile->rememberOrder($order->tracking_token);
        }

        return view('store.tracking', [
            'order' => $order,
            'justPlaced' => session('order_placed') === $order->code,
            'justUpdated' => session('order_updated') === $order->code,
            'canAddMore' => $canAddMore,
            'whatsappUrl' => WhatsApp::link($storefront->whatsappNumber(), WhatsApp::orderMessage($order)),
        ]);
    }
}
