<?php

namespace App\Console\Commands;

use App\Domain\Orders\ResetOrdersData;
use Illuminate\Console\Command;

/**
 * Reinicia los pedidos de prueba (D-46). Sin --confirmar solo muestra lo que borraría.
 *
 * Uso:
 *   php artisan icomez:reiniciar-pedidos                     (ver qué se borraría)
 *   php artisan icomez:reiniciar-pedidos --confirmar         (borrar, pregunta antes)
 *   php artisan icomez:reiniciar-pedidos --confirmar --force (borrar sin preguntar)
 *   --conservar-clientes  deja los clientes y sus cuentas
 */
class ResetOrdersCommand extends Command
{
    protected $signature = 'icomez:reiniciar-pedidos
        {--confirmar : Borra de verdad (sin esto solo muestra lo que borraría)}
        {--conservar-clientes : No borra los clientes ni sus cuentas de tienda}
        {--force : No pedir confirmación}';

    protected $description = 'Borra pedidos de prueba y todo lo relacionado (pagos, guías, entregas, comisiones, clientes) y reinicia la numeración';

    public function handle(ResetOrdersData $reset): int
    {
        $withCustomers = ! $this->option('conservar-clientes');
        $counts = $reset->preview($withCustomers);

        $this->table(['Qué', 'Cantidad'], collect($counts)->map(fn (int $count, string $label) => [$label, $count])->values()->all());
        $this->line('No se toca: catálogo, productos, proveedores, ofertas, zonas, personal, vendedores, temas ni configuración.');

        if (! $this->option('confirmar')) {
            $this->warn('Vista previa: no se borró nada. Para borrar agrega --confirmar.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Esto borra los datos de arriba y no se puede deshacer (haz un respaldo antes). ¿Continuar?')) {
            $this->info('Cancelado: no se borró nada.');

            return self::FAILURE;
        }

        $reset->handle($withCustomers);
        $this->info('Listo: pedidos reiniciados. El próximo pedido será PED-'.now()->year.'-000001.');

        return self::SUCCESS;
    }
}
