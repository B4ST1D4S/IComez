<?php

namespace App\Console\Commands;

use App\Domain\CatalogSync\ResetSupplierPriceTest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deshace las pruebas de «Pedir costos al proveedor» de un proveedor (enlaces y costos que registró).
 */
class ResetSupplierPriceTestCommand extends Command
{
    protected $signature = 'icomez:reiniciar-costos-proveedor {proveedor : Nombre exacto del proveedor} {--force : No pedir confirmación}';

    protected $description = 'Borra los enlaces de precios y los costos que registró un proveedor (deja sus ofertas en costo pendiente)';

    public function handle(ResetSupplierPriceTest $reset): int
    {
        $name = trim((string) $this->argument('proveedor'));
        $suppliers = DB::table('suppliers')->whereRaw('lower(trim(name)) = ?', [mb_strtolower($name)])->get(['id', 'name', 'organization_id']);

        if ($suppliers->isEmpty()) {
            $this->error("No existe el proveedor «{$name}».");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Se borrarán los enlaces y costos registrados de «{$name}» ({$suppliers->count()}). ¿Continuar?")) {
            return self::FAILURE;
        }

        foreach ($suppliers as $supplier) {
            $result = $reset->handle((int) $supplier->id);
            $this->info("{$supplier->name} (organización {$supplier->organization_id}): ".json_encode($result));
        }

        return self::SUCCESS;
    }
}
