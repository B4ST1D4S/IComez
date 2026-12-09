<?php

namespace App\Domain\Pricing;

use App\Enums\PriceRounding;

/**
 * Datos de entrada del motor de precios. Montos en pesos enteros; porcentajes como
 * cadenas decimales (ej. "19.00") para no perder precisión.
 */
final readonly class PricingInput
{
    public function __construct(
        /** Costo del proveedor sin IVA, por la base indicada (unidad, paquete o caja). */
        public int $supplierCost,
        /** Unidades que trae esa base (1 si el costo es por unidad). */
        public int $unitsPerBasis,
        /** IVA que cobra el proveedor sobre el costo. */
        public string $supplierTaxRate,
        /** Transporte/recogida desde el proveedor, por unidad. */
        public int $inboundCost,
        /** Empaque por unidad. */
        public int $packagingCost,
        /** Componente fijo de la comisión de la pasarela, por venta. */
        public int $paymentFeeFixed,
        /** % de la pasarela sobre el total cobrado. */
        public string $paymentFeePercent,
        /** % de comisión del vendedor sobre el total (Fase 2; 0 por ahora). */
        public string $sellerCommissionPercent,
        /** Otros % sobre el total cobrado. */
        public string $otherPercent,
        /** Margen objetivo sobre el precio de venta antes de IVA. */
        public string $marginPercent,
        /** Tarifa de IVA de venta del producto. */
        public string $saleTaxRate,
        /** Si IComez es responsable de IVA (ADR-005). */
        public bool $isVatResponsible,
        public PriceRounding $rounding = PriceRounding::None,
        /** Ganancia fija en pesos por unidad (antes de IVA). Si es > 0, el margen % debe ser 0. */
        public int $marginAmount = 0,
        /** Gastos propios por unidad: envío incluido en el precio + otros gastos. */
        public int $extraCosts = 0,
    ) {}

    /**
     * Copia con algunos valores cambiados (para la vista previa del panel).
     *
     * @param  array<string, mixed>  $changes
     */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
