<?php

namespace App\Console\Commands;

use App\Domain\Catalog\CatalogAutopilot;
use App\Domain\Catalog\ProductPromotions;
use App\Models\Organization;
use App\Support\CurrentOrganization;
use Illuminate\Console\Command;

/**
 * Tareas automáticas de cada organización (ADR-018): publica lo importado de categorías
 * con «Publicar solo» en cuanto termina de descargar su foto, y arranca o termina las
 * promociones con fecha (ADR-021). Corre cada 5 minutos.
 */
class AutomationCommand extends Command
{
    protected $signature = 'icomez:automation';

    protected $description = 'Ejecuta las reglas automáticas del catálogo (publicación por categoría y promociones con fecha)';

    public function handle(CatalogAutopilot $autopilot, ProductPromotions $promotions, CurrentOrganization $current): int
    {
        foreach (Organization::query()->get() as $organization) {
            $current->set($organization);
            $promoted = $promotions->syncScheduled();

            if ($promoted['started'] + $promoted['ended'] > 0) {
                $this->info("{$organization->name}: {$promoted['started']} promociones iniciadas y {$promoted['ended']} terminadas.");
            }

            $published = $autopilot->publishReady();

            if ($published > 0) {
                $this->info("{$organization->name}: {$published} productos publicados automáticamente.");
            }

            $current->forget();
        }

        return self::SUCCESS;
    }
}
