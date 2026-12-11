<?php

namespace App\Domain\Pricing;

use App\Models\ProductVariant;

/**
 * Arma la entrada del motor de precios a partir de una variante, su producto,
 * su categoría, la oferta de costo y la configuración de la organización.
 *
 * Ganancia (ADR-012): pesos fijos del producto si los tiene; si no, margen % sobre el
 * precio de venta (propio o de la categoría). Gastos propios por unidad (envío incluido
 * y otros) se suman al costo.
 */
class VariantPricing
{
    public function __construct(private PriceCalculator $calculator) {}

    /**
     * Lo que falta definir para poder calcular el precio de la variante.
     *
     * @return list<string>
     */
    public function missingRequirements(ProductVariant $variant): array
    {
        $product = $variant->product;
        $organization = $product->organization;
        $missing = [];

        if (! $organization->hasTaxConfiguration()) {
            $missing[] = 'Definir en Configuración si IComez es responsable de IVA.';
        }

        if (! $product->hasMarginDefined()) {
            $missing[] = 'Definir la ganancia del producto (% o pesos) o el margen de su categoría.';
        }

        if ($organization->is_vat_responsible && $product->resolvedTaxRate() === null) {
            $missing[] = 'Definir la tarifa de IVA del producto o de su categoría.';
        }

        $offer = $variant->costOffer();

        if ($offer === null) {
            $missing[] = 'Registrar al menos una oferta de proveedor activa.';
        } elseif ($offer->cost_pending) {
            $missing[] = 'El proveedor aún no ha registrado el costo (pídeselo desde su ficha: «Pedir costos al proveedor»).';
        }

        return $missing;
    }

    /** Entrada del motor para la variante, o null si faltan datos (ver missingRequirements). */
    public function input(ProductVariant $variant): ?PricingInput
    {
        if ($this->missingRequirements($variant) !== []) {
            return null;
        }

        $product = $variant->product;
        $organization = $product->organization;
        $offer = $variant->costOffer();
        $marginAmount = $product->margin_amount;

        return new PricingInput(
            supplierCost: $offer->cost,
            unitsPerBasis: $offer->units_per_basis,
            supplierTaxRate: (string) $offer->cost_tax_rate,
            inboundCost: $offer->inbound_cost,
            packagingCost: $organization->packaging_cost,
            paymentFeeFixed: $organization->payment_fee_fixed,
            paymentFeePercent: (string) $organization->payment_fee_percent,
            sellerCommissionPercent: '0',
            otherPercent: (string) $organization->other_cost_percent,
            marginPercent: $marginAmount !== null ? '0' : (string) $product->resolvedMarginPercent(),
            saleTaxRate: $product->resolvedTaxRate() ?? '0',
            isVatResponsible: (bool) $organization->is_vat_responsible,
            rounding: $organization->price_rounding,
            marginAmount: $marginAmount ?? 0,
            extraCosts: $product->extraUnitCosts(),
        );
    }

    /** Desglose de precio o null si faltan datos (ver missingRequirements). */
    public function breakdown(ProductVariant $variant): ?PriceBreakdown
    {
        $input = $this->input($variant);

        return $input === null ? null : $this->calculator->calculate($input);
    }
}
