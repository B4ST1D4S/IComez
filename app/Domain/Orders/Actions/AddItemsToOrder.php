<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderLineWriter;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierConfirmations;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «Pedido vivo» (ADR-013): mientras IComez no confirma el pedido, el cliente puede
 * sumarle productos desde la tienda sin volver a diligenciar datos ni pagar otro envío.
 * El envío nunca sube: se conserva el cobrado o baja a gratis si se alcanza el umbral.
 */
class AddItemsToOrder
{
    public function __construct(private OrderLineWriter $lines) {}

    /**
     * @param  array<int, int>  $items  variante => cantidad
     */
    public function handle(Order $order, array $items): Order
    {
        if ($items === []) {
            throw new OrderRuleException('No hay productos para sumar.');
        }

        return DB::transaction(function () use ($order, $items): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->acceptsCustomerAdditions()) {
                throw new OrderRuleException("El pedido {$order->code} ya fue confirmado. Haz un pedido nuevo con estos productos.");
            }

            $lines = $this->lines->lockSellableLines($items);
            $isVatResponsible = (bool) $order->organization->is_vat_responsible;
            $added = [];

            foreach ($lines as [$variant, $quantity]) {
                $this->lines->add($order, $variant, $quantity, $isVatResponsible);
                $added[] = "{$quantity} × {$variant->displayName()}";
            }

            $totals = OrderItem::query()->where('order_id', $order->id)
                ->selectRaw('coalesce(sum(line_total), 0) as subtotal, coalesce(sum(tax_amount), 0) as tax')
                ->first();
            $subtotal = (int) $totals?->getAttribute('subtotal');
            $zoneFee = $order->shippingZone?->feeFor($subtotal);
            $shippingFee = $zoneFee === null ? $order->shipping_fee : min($order->shipping_fee, $zoneFee);

            $order->forceFill([
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'tax_total' => (int) $totals?->getAttribute('tax'),
                'total' => $subtotal - $order->discount_total + $shippingFee,
            ])->save();

            OrderHistory::record($order, 'commercial', $order->status->value, $order->status->value, note: Str::limit('El cliente sumó al pedido: '.implode(', ', $added), 250));

            // Lo nuevo también se consulta al proveedor (ADR-018).
            app(SupplierConfirmations::class)->requestFor($order->load('items'));

            return $order;
        });
    }
}
