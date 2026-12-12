<?php

namespace App\Domain\Sellers;

use App\Domain\Pricing\InvalidPricingException;
use App\Domain\Pricing\VariantPricing;
use App\Enums\CommissionBasis;
use App\Models\Order;
use App\Models\OrderItem;

/**
 * Liquidación de la base de comisión de un pedido (ADR-017, D-33).
 *
 * Sobre la venta: productos − descuentos (sin envío).
 *
 * Sobre la ganancia, todo lo que cuesta vender se descuenta antes de aplicar el %:
 *
 *     ganancia = productos − IVA − costo del proveedor − gastos fijos por unidad
 *                − gastos % sobre la venta − descuentos (sin su IVA) − mensajería que asume la tienda
 *
 * - Costo del proveedor y gastos: los que cada línea guardó al venderse (no cambian si
 *   el proveedor sube el costo después). Pedidos anteriores sin ese dato usan la
 *   configuración actual; si el costo no se conoce, esa línea no deja ganancia y se avisa.
 * - Gastos fijos por unidad: flete de entrada, empaque, pasarela fija, envío incluido en
 *   el precio y otros gastos del producto. Gastos %: pasarela % + otros %.
 * - Mensajería: costo real registrado en el pedido; si no se registró y el envío fue gratis
 *   para el cliente, se toma la tarifa de la zona. Solo resta lo que la tienda pone de su
 *   bolsillo; si el cliente pagó el envío completo no afecta.
 * - Si la ganancia es cero o negativa, la base es 0: no hay comisión sin ganancia.
 */
class CommissionLiquidation
{
    public function __construct(private VariantPricing $pricing) {}

    /**
     * @return array{base: int, breakdown: array<string, int|string|bool|null>}
     */
    public function liquidate(Order $order, CommissionBasis $basis): array
    {
        $order->loadMissing(['items.variant.product', 'shippingZone']);

        if ($basis === CommissionBasis::Sale) {
            $base = max(0, $order->subtotal - $order->discount_total);

            return ['base' => $base, 'breakdown' => ['sale' => $order->subtotal, 'discount' => $order->discount_total]];
        }

        $sale = 0;
        $tax = 0;
        $supplierCost = 0;
        $expenses = 0;
        $unknownCostLines = 0;

        foreach ($order->items as $item) {
            $sale += $item->line_total;
            $tax += $item->tax_amount;
            [$unitCost, $unitExpenses, $expensePercent] = $this->costsOf($item);

            if ($unitCost === null) {
                // Sin costo conocido la línea no deja ganancia: se excluye entera.
                $unknownCostLines++;
                $sale -= $item->line_total;
                $tax -= $item->tax_amount;

                continue;
            }

            $supplierCost += $unitCost * $item->quantity;
            $expenses += $unitExpenses * $item->quantity
                + (int) bcceil(bcdiv(bcmul((string) $item->line_total, $expensePercent, 4), '100', 4));
        }

        $discount = min($order->discount_total, $sale);
        $discountTax = $sale > 0 ? (int) bcround(bcdiv(bcmul((string) $discount, (string) $tax, 4), (string) $sale, 4), 0) : 0;

        [$shippingCost, $shippingSource] = $this->shippingCost($order);
        $shippingAbsorbed = max(0, $shippingCost - $order->shipping_fee);

        $profit = $sale - $tax - $supplierCost - $expenses - ($discount - $discountTax) - $shippingAbsorbed;

        return [
            'base' => max(0, $profit),
            'breakdown' => [
                'sale' => $sale,
                'tax' => $tax - $discountTax,
                'supplier_cost' => $supplierCost,
                'expenses' => $expenses,
                'discount' => $discount - $discountTax,
                'shipping_charged' => $order->shipping_fee,
                'shipping_cost' => $shippingCost,
                'shipping_cost_source' => $shippingSource,
                'shipping_absorbed' => $shippingAbsorbed,
                'profit' => $profit,
                'unknown_cost_lines' => $unknownCostLines,
            ],
        ];
    }

    /**
     * Costo por unidad, gastos fijos por unidad y gastos % de la línea: los guardados al
     * vender o, si la línea es anterior a D-33, los de la configuración actual.
     *
     * @return array{0: ?int, 1: int, 2: string}
     */
    private function costsOf(OrderItem $item): array
    {
        if ($item->unit_cost !== null && $item->unit_expenses !== null && $item->expense_percent !== null) {
            return [$item->unit_cost, $item->unit_expenses, (string) $item->expense_percent];
        }

        try {
            $current = $item->variant !== null ? $this->pricing->breakdown($item->variant) : null;
        } catch (InvalidPricingException) {
            $current = null;
        }

        return [
            $item->unit_cost ?? $current?->unitCost,
            $item->unit_expenses ?? ($current !== null ? $current->fixedCosts - $current->unitCost : 0),
            $item->expense_percent !== null ? (string) $item->expense_percent : ($current->variablePercent ?? '0'),
        ];
    }

    /**
     * Costo de mensajería del pedido y de dónde sale.
     *
     * @return array{0: int, 1: string} registered | zone | charged
     */
    private function shippingCost(Order $order): array
    {
        if ($order->shipping_cost !== null) {
            return [$order->shipping_cost, 'registered'];
        }

        if ($order->shipping_fee === 0 && $order->shippingZone !== null) {
            return [$order->shippingZone->fee, 'zone'];
        }

        return [$order->shipping_fee, 'charged'];
    }
}
