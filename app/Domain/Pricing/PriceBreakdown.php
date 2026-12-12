<?php

namespace App\Domain\Pricing;

/**
 * Resultado del motor de precios para una unidad.
 */
final readonly class PriceBreakdown
{
    public function __construct(
        /** Costo efectivo por unidad (incluye IVA del proveedor si no es descontable). */
        public int $unitCost,
        /** Costos fijos por unidad: costo + transporte + empaque + fijo de pasarela. */
        public int $fixedCosts,
        /** Suma de porcentajes variables sobre el total cobrado (pasarela + comisión + otros), en %. */
        public string $variablePercent,
        /** Tarifa de IVA que se cobra al cliente (0 si no es responsable de IVA). */
        public string $appliedTaxRate,
        /** Precio mínimo al público (IVA incluido) que garantiza el margen objetivo, ya redondeado. */
        public int $minimumPrice,
    ) {}

    /**
     * Analiza un precio de venta concreto (IVA incluido).
     *
     * @return array{revenue: int, tax: int, variable_costs: int, profit: int, margin_percent: string}
     */
    public function analyze(int $price): array
    {
        $taxFactor = bcadd('1', bcdiv($this->appliedTaxRate, '100', 10), 10);
        $revenue = bcdiv((string) $price, $taxFactor, 10);
        $variableCosts = bcmul((string) $price, bcdiv($this->variablePercent, '100', 10), 10);
        $profit = bcsub(bcsub($revenue, (string) $this->fixedCosts, 10), $variableCosts, 10);
        $margin = bccomp($revenue, '0', 10) === 1
            ? bcmul(bcdiv($profit, $revenue, 10), '100', 10)
            : '0';

        $roundedRevenue = (int) bcround($revenue, 0);

        return [
            'revenue' => $roundedRevenue,
            'tax' => $price - $roundedRevenue,
            'variable_costs' => (int) bcround($variableCosts, 0),
            'profit' => (int) bcround($profit, 0),
            'margin_percent' => bcround($margin, 2),
        ];
    }

    /**
     * Precio más bajo (IVA incluido) que no da pérdida: cubre costos fijos, IVA y
     * porcentajes sobre la venta con ganancia cero. Piso de las promociones.
     */
    public function breakEvenPrice(): int
    {
        $taxFactor = bcadd('1', bcdiv($this->appliedTaxRate, '100', 10), 10);
        $denominator = bcsub('1', bcmul(bcdiv($this->variablePercent, '100', 10), $taxFactor, 10), 10);

        if (bccomp($denominator, '0', 10) <= 0) {
            return $this->minimumPrice;
        }

        $price = bcdiv(bcmul((string) $this->fixedCosts, $taxFactor, 10), $denominator, 10);
        $whole = bcadd($price, '0', 0);

        return (int) (bccomp($price, $whole, 10) === 1 ? bcadd($whole, '1', 0) : $whole);
    }

    public function isBelowMinimum(int $price): bool
    {
        return $price < $this->minimumPrice;
    }
}
