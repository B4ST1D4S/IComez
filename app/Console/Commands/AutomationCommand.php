<?php

namespace App\Console\Commands;

use App\Domain\Catalog\CatalogAutopilot;
use App\Models\Organization;
use App\Support\CurrentOrganization;
use Illuminate\Console\Command;

/**
 * Tareas automáticas de cada organización (ADR-018): publica lo importado de categorías
 * con «Publicar solo» en cuanto termina de descargar su foto. Corre cada 5 minutos.
 */
class AutomationCommand extends Command
{
    protected $signature = 'icomez:automation';

    protected $description = 'Ejecuta las reglas automáticas del catálogo (publicación por categoría)';

    public function handle(CatalogAutopilot $autopilot, CurrentOrganization $current): int
    {
        foreach (Organization::query()->get() as $organization) {
            $current->set($organization);
            $published = $autopilot->publishReady();

            if ($published > 0) {
                $this->info("{$organization->name}: {$published} productos publicados automáticamente.");
            }

            $current->forget();
        }

        return self::SUCCESS;
    }
}
