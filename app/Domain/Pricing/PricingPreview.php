<?php

namespace App\Domain\Pricing;

use App\Models\Product;
use App\Models\ProductVariant;

/**
 * Vista previa del precio mientras se edita el producto en el panel: toma los valores
 * guardados de la variante y los reemplaza por lo que el usuario está escribiendo.
 * No guarda nada.
 */
class PricingPreview
{
    public function __construct(private VariantPricing $pricing, private PriceCalculator $calculator) {}

    /**
     * @param  array{cost?: mixed, cost_tax_rate?: mixed, inbound_cost?: mixed, margin_mode?: mixed, margin_percent?: mixed, margin_amount?: mixed, tax_rate?: mixed, shipping_included?: mixed, extra_cost?: mixed}  $state
     * @return array{breakdown: ?PriceBreakdown, input: ?PricingInput, missing: list<string>, error: ?string}
     */
    public function forState(Product $product, ProductVariant $variant, array $state): array
    {
        $product = $product->replicate();
        $byAmount = ($state['margin_mode'] ?? 'percent') === 'amount';
        $product->margin_amount = $byAmount ? self::int($state['margin_amount'] ?? null) : null;
        $product->margin_percent = $byAmount ? null : self::decimal($state['margin_percent'] ?? null);
        $product->tax_rate = self::decimal($state['tax_rate'] ?? null);
        $product->shipping_included = self::int($state['shipping_included'] ?? null);
        $product->extra_cost = self::int($state['extra_cost'] ?? null);

        $variant = clone $variant;
        $variant->setRelation('product', $product);

        $missing = $this->pricing->missingRequirements($variant);
        $input = $this->pricing->input($variant);

        if ($input === null) {
            return ['breakdown' => null, 'input' => null, 'missing' => $missing, 'error' => null];
        }

        $changes = array_filter([
            'supplierCost' => self::int($state['cost'] ?? null),
            'supplierTaxRate' => self::decimal($state['cost_tax_rate'] ?? null),
            'inboundCost' => array_key_exists('inbound_cost', $state) ? (self::int($state['inbound_cost']) ?? 0) : null,
        ], fn ($value) => $value !== null);
        $input = $input->with($changes);

        try {
            return ['breakdown' => $this->calculator->calculate($input), 'input' => $input, 'missing' => [], 'error' => null];
        } catch (InvalidPricingException $exception) {
            return ['breakdown' => null, 'input' => $input, 'missing' => [], 'error' => $exception->getMessage()];
        }
    }

    private static function int(mixed $value): ?int
    {
        $digits = is_string($value) ? str_replace('.', '', $value) : $value;

        return is_numeric($digits) ? (int) $digits : null;
    }

    private static function decimal(mixed $value): ?string
    {
        return is_numeric($value) ? (string) $value : null;
    }
}
