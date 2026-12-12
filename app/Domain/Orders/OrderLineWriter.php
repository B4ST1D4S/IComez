<?php

namespace App\Domain\Orders;

use App\Domain\Pricing\InvalidPricingException;
use App\Domain\Pricing\VariantPricing;
use App\Enums\FulfillmentSource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;

/**
 * Valida y escribe las líneas de un pedido. Lo usan la creación del pedido y la
 * suma de productos a un pedido abierto, para que ambas apliquen las mismas reglas:
 * precio y disponibilidad leídos de la base de datos con las variantes bloqueadas,
 * reserva del stock propio que alcance e IVA incluido calculado con bcmath.
 */
final class OrderLineWriter
{
    public function __construct(private VariantPricing $pricing) {}

    /**
     * Bloquea las variantes (en orden de id, para evitar interbloqueos) y devuelve las
     * líneas vendibles. Lanza OrderRuleException si algo ya no está disponible.
     *
     * @param  array<int, int>  $items  variante => cantidad
     * @return list<array{0: ProductVariant, 1: int}>
     */
    public function lockSellableLines(array $items): array
    {
        ksort($items);

        $variants = ProductVariant::query()
            ->whereKey(array_keys($items))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $variants->load(['product.organization', 'product.category.parent', 'offers']);

        $problems = [];
        $lines = [];

        foreach ($items as $variantId => $quantity) {
            $variant = $variants->get($variantId);

            if (! $variant instanceof ProductVariant || ! $variant->is_active || ! $variant->product->status->isVisibleInStore() || $variant->price === null) {
                $problems[] = 'Uno de los productos ya no está disponible.';

                continue;
            }

            if ($quantity < 1) {
                continue;
            }

            if (! $variant->isSellable()) {
                $problems[] = "«{$variant->displayName()}» se agotó.";

                continue;
            }

            $lines[] = [$variant, $quantity];
        }

        if ($problems !== [] || $lines === []) {
            throw new OrderRuleException('Revisa tu pedido:', $problems === [] ? ['Tu pedido está vacío.'] : array_values(array_unique($problems)));
        }

        return $lines;
    }

    /** Agrega la línea al pedido y reserva el stock propio si alcanza. */
    public function add(Order $order, ProductVariant $variant, int $quantity, bool $isVatResponsible): OrderItem
    {
        $unitPrice = (int) $variant->price;
        $lineTotal = $unitPrice * $quantity;
        $taxRate = $isVatResponsible ? ($variant->product->resolvedTaxRate() ?? '0') : '0';

        $fromOwnStock = $variant->availableOwnStock() >= $quantity;

        if ($fromOwnStock) {
            $variant->forceFill(['reserved_stock' => $variant->reserved_stock + $quantity])->save();
        }

        try {
            $breakdown = $this->pricing->breakdown($variant);
        } catch (InvalidPricingException) {
            $breakdown = null;
        }

        $item = new OrderItem;
        $item->forceFill([
            'organization_id' => $order->organization_id,
            'order_id' => $order->id,
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->id,
            'product_name' => $variant->product->name,
            'variant_name' => $variant->name,
            'sku' => $variant->sku,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_total' => $lineTotal,
            'tax_rate' => $taxRate,
            'tax_amount' => self::includedTax($lineTotal, $taxRate),
            'fulfillment_source' => $fromOwnStock ? FulfillmentSource::OwnStock : FulfillmentSource::Supplier,
            'supplier_offer_id' => $fromOwnStock ? null : $variant->costOffer()?->id,
            'unit_cost' => $breakdown?->unitCost,
            // Gastos vigentes al vender, para liquidar comisiones sobre la ganancia (D-33).
            'unit_expenses' => $breakdown !== null ? $breakdown->fixedCosts - $breakdown->unitCost : null,
            'expense_percent' => $breakdown?->variablePercent,
        ])->save();

        return $item;
    }

    /** IVA contenido en un valor con IVA incluido: valor × t / (100 + t), redondeado al peso. */
    public static function includedTax(int $amountWithTax, string $taxRate): int
    {
        if (bccomp($taxRate, '0', 2) <= 0) {
            return 0;
        }

        $tax = bcdiv(bcmul((string) $amountWithTax, $taxRate, 4), bcadd('100', $taxRate, 4), 4);

        return (int) bcround($tax, 0);
    }
}
