<?php

namespace App\Console\Commands;

use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\SyncCatalogSource;
use App\Models\CatalogSource;
use App\Support\CurrentOrganization;
use Illuminate\Console\Command;

/**
 * Sincroniza los catálogos en línea de proveedores autorizados a los que les toca
 * según su intervalo (o todos con --force). Lo ejecuta el programador cada 15 minutos.
 */
class SyncCatalogsCommand extends Command
{
    protected $signature = 'icomez:sync-catalogs {--force : Sincroniza todas las fuentes activas sin esperar el intervalo} {--source= : Solo la fuente con este id}';

    protected $description = 'Actualiza costos y disponibilidad desde los catálogos en línea de los proveedores';

    public function handle(SyncCatalogSource $sync, CurrentOrganization $organization): int
    {
        $sources = CatalogSource::withoutGlobalScopes()
            ->with(['supplier' => fn ($query) => $query->withoutGlobalScopes(), 'organization'])
            ->where('is_active', true)
            ->when($this->option('source'), fn ($query, $id) => $query->whereKey($id))
            ->get();

        $failures = 0;

        foreach ($sources as $source) {
            if (! $this->option('force') && ! $source->isDue()) {
                continue;
            }

            $organization->set($source->organization);

            try {
                $result = $sync->fromRemote($source);
                $this->info("{$source->supplier->name}: {$result->summary()}");
            } catch (CatalogSyncException $exception) {
                $failures++;
                $this->error("{$source->supplier->name}: {$exception->getMessage()}");
            }

            $organization->forget();
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
