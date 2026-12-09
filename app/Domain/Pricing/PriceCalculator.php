<?php

namespace App\Domain\Pricing;

/**
 * Motor de precios (sección 12 del prompt maestro, ADR-005).
 *
 * Sea P el precio al público con IVA, t la tarifa de IVA de venta (0 si IComez no es
 * responsable), R = P / (1 + t) el ingreso sin IVA, F los costos fijos por unidad,
 * s la suma de porcentajes que se cobran sobre P (pasarela, comisión, otros) y m el
 * margen objetivo sobre R. La utilidad debe ser m·R:
 *
 *     R − F − s·P = m·R   ⇒   R = F / (1 − m − s·(1 + t))   y   P = R·(1 + t)
 *
 * Con t = 0 se reduce a la fórmula del documento: P = F / (1 − m − s).
 * El precio mínimo se redondea siempre hacia arriba para no perder margen.
 */
final class PriceCalculator
{
    private const SCALE = 10;

    public function calculate(PricingInput $input): PriceBreakdown
    {
        $this->validate($input);

        $unitCost = $this->unitCost($input);
        $fixedCosts = $unitCost + $input->inboundCost + $input->packagingCost + $input->paymentFeeFixed + $input->extraCosts;

        $variablePercent = bcadd(bcadd($input->paymentFeePercent, $input->sellerCommissionPercent, self::SCALE), $input->otherPercent, self::SCALE);
        $appliedTaxRate = $input->isVatResponsible ? $input->saleTaxRate : '0';

        $m = bcdiv($input->marginPercent, '100', self::SCALE);
        $s = bcdiv($variablePercent, '100', self::SCALE);
        $taxFactor = bcadd('1', bcdiv($appliedTaxRate, '100', self::SCALE), self::SCALE);

        $denominator = bcsub(bcsub('1', $m, self::SCALE), bcmul($s, $taxFactor, self::SCALE), self::SCALE);

        if (bccomp($denominator, '0', self::SCALE) <= 0) {
            throw new InvalidPricingException('El margen más los porcentajes sobre la venta suman 100 % o más; no existe un precio que los cubra.');
        }

        // Ganancia en pesos: se suma a los costos fijos; ganancia %: va en el denominador.
        $revenue = bcdiv((string) ($fixedCosts + $input->marginAmount), $denominator, self::SCALE);
        $price = bcmul($revenue, $taxFactor, self::SCALE);
        $minimumPrice = $input->rounding->apply($this->ceil($price));

        return new PriceBreakdown(
            unitCost: $unitCost,
            fixedCosts: $fixedCosts,
            variablePercent: $this->normalize($variablePercent),
            appliedTaxRate: $this->normalize($appliedTaxRate),
            minimumPrice: $minimumPrice,
        );
    }

    /**
     * Costo por unidad. Si IComez no es responsable de IVA, el IVA del proveedor es costo.
     */
    private function unitCost(PricingInput $input): int
    {
        $cost = (string) $input->supplierCost;

        if (! $input->isVatResponsible) {
            $cost = bcmul($cost, bcadd('1', bcdiv($input->supplierTaxRate, '100', self::SCALE), self::SCALE), self::SCALE);
        }

        return $this->ceil(bcdiv($cost, (string) $input->unitsPerBasis, self::SCALE));
    }

    private function validate(PricingInput $input): void
    {
        if ($input->supplierCost < 0 || $input->inboundCost < 0 || $input->packagingCost < 0 || $input->paymentFeeFixed < 0 || $input->extraCosts < 0 || $input->marginAmount < 0) {
            throw new InvalidPricingException('Los costos no pueden ser negativos.');
        }

        if ($input->unitsPerBasis < 1) {
            throw new InvalidPricingException('Las unidades por base deben ser al menos 1.');
        }

        foreach ([
            'margen' => $input->marginPercent,
            'IVA de venta' => $input->saleTaxRate,
            'IVA del proveedor' => $input->supplierTaxRate,
            'pasarela' => $input->paymentFeePercent,
            'comisión' => $input->sellerCommissionPercent,
            'otros' => $input->otherPercent,
        ] as $label => $value) {
            if (! is_numeric($value) || bccomp($value, '0', self::SCALE) < 0) {
                throw new InvalidPricingException("El porcentaje de {$label} no es válido.");
            }
        }
    }

    /** Techo de un decimal en cadena, como entero en pesos. */
    private function ceil(string $value): int
    {
        return (int) bcceil($value);
    }

    private function normalize(string $value): string
    {
        return rtrim(rtrim(bcadd($value, '0', 4), '0'), '.') ?: '0';
    }
}
