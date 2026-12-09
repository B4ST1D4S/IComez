<?php

namespace App\Domain\Orders\StockCheckers;

use App\Models\Supplier;

/**
 * Consulta de existencia en la API de un proveedor (ADR-018). Cada integración real
 * implementa esta interfaz y se registra en StockCheckerRegistry.
 */
interface SupplierStockChecker
{
    /** Atiende a este proveedor (por ejemplo, porque tiene credenciales de su API). */
    public function supports(Supplier $supplier): bool;

    /**
     * Existencia por referencia del proveedor: referencia => hay la cantidad pedida.
     * Debe lanzar StockCheckFailed si la API no responde o la respuesta no es confiable.
     *
     * @param  array<string, int>  $quantities  referencia => cantidad pedida
     * @return array<string, bool>
     */
    public function check(Supplier $supplier, array $quantities): array;
}
