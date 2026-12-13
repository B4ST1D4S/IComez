<?php

use App\Domain\CatalogSync\ResetSupplierPriceTest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Una sola vez (pedido del dueño, 2026-12-13): deshace las pruebas en producción de «Pedir
 * costos al proveedor» con Variedades Castaño. Ese proveedor no tenía ningún costo real:
 * sus enlaces se borran y sus ofertas quedan en costo 0 / pendiente. No se puede revertir.
 */
return new class extends Migration
{
    public function up(): void
    {
        $suppliers = DB::table('suppliers')->whereRaw('lower(trim(name)) = ?', ['variedades castaño'])->pluck('id');

        foreach ($suppliers as $supplierId) {
            Log::info('Reinicio de pruebas de costos de Variedades Castaño', ['supplier_id' => $supplierId, ...app(ResetSupplierPriceTest::class)->handle((int) $supplierId)]);
        }
    }

    public function down(): void
    {
        // Irreversible: los costos de prueba no se guardan.
    }
};
