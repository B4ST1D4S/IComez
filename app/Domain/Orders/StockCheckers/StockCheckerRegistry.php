<?php

namespace App\Domain\Orders\StockCheckers;

use App\Models\Supplier;

/**
 * Integraciones de existencia disponibles (ADR-018). Por ahora no hay ninguna: los
 * proveedores en modo «api» siguen recibiendo la consulta por enlace hasta que se conecte
 * su API (se agrega la clase al arreglo de config icomez.stock_checkers).
 */
class StockCheckerRegistry
{
    public function for(Supplier $supplier): ?SupplierStockChecker
    {
        foreach ((array) config('icomez.stock_checkers', []) as $class) {
            $checker = app($class);

            if ($checker instanceof SupplierStockChecker && $checker->supports($supplier)) {
                return $checker;
            }
        }

        return null;
    }
}
