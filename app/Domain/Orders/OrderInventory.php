<?php

namespace App\Domain\Orders;

use App\Enums\FulfillmentSource;
use App\Enums\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;

/**
 * Reservas de stock propio ligadas a pedidos (ADR-004). Las líneas que salen del
 * proveedor no tocan el stock propio. Debe llamarse dentro de una transacción.
 */
class OrderInventory
{
    /** Libera las reservas del pedido (al cancelar). */
    public function release(Order $order): void
    {
        foreach ($this->ownStockItems($order) as [$item, $variant]) {
            $variant->forceFill(['reserved_stock' => max(0, $variant->reserved_stock - $item->quantity)])->save();
        }
    }

    /** Convierte las reservas en salidas de inventario (al completar el pedido). */
    public function consume(Order $order, User $user): void
    {
        foreach ($this->ownStockItems($order) as [$item, $variant]) {
            $newStock = max(0, $variant->own_stock - $item->quantity);

            $variant->forceFill([
                'own_stock' => $newStock,
                'reserved_stock' => max(0, $variant->reserved_stock - $item->quantity),
            ])->save();

            $movement = new InventoryMovement([
                'product_variant_id' => $variant->id,
                'type' => InventoryMovementType::Exit,
                'quantity' => -$item->quantity,
                'stock_after' => $newStock,
                'reason' => "Venta {$order->code}",
                'user_id' => $user->id,
            ]);
            $movement->forceFill([
                'organization_id' => $order->organization_id,
                'reference_type' => $order->getMorphClass(),
                'reference_id' => $order->id,
            ])->save();
        }
    }

    /**
     * Líneas de stock propio con su variante bloqueada para escritura.
     *
     * @return iterable<array{0: OrderItem, 1: ProductVariant}>
     */
    private function ownStockItems(Order $order): iterable
    {
        $items = $order->items()->where('fulfillment_source', FulfillmentSource::OwnStock->value)->whereNotNull('product_variant_id')->get();

        foreach ($items as $item) {
            $variant = ProductVariant::query()->whereKey($item->product_variant_id)->lockForUpdate()->first();

            if ($variant !== null) {
                yield [$item, $variant];
            }
        }
    }
}
