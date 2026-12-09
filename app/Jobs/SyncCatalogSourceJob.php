<?php

namespace App\Jobs;

use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\SyncCatalogSource;
use App\Models\CatalogSource;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sincroniza un catálogo en segundo plano. Se usa para los catálogos de lectura lenta (Treinta
 * recorre muchas páginas públicas y tarda minutos); el resultado queda en la fuente y en el
 * historial de sincronizaciones, igual que una sincronización desde el botón.
 */
class SyncCatalogSourceJob implements ShouldQueue
{
    use Queueable;

    /** Una lectura completa de Treinta puede tardar varios minutos. */
    public int $timeout = 1800;

    public int $tries = 1;

    /** Va en su propia fila («sync»): las fotos y lo demás no esperan detrás de una sincronización. */
    public const QUEUE = 'sync';

    public function __construct(public int $catalogSourceId, public ?int $userId = null)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(SyncCatalogSource $sync, CurrentOrganization $organization): void
    {
        $source = CatalogSource::query()->withoutGlobalScopes()->with('organization')->find($this->catalogSourceId);

        if ($source === null) {
            return;
        }

        $organization->set($source->organization);
        $user = $this->userId !== null ? User::query()->find($this->userId) : null;

        try {
            $sync->fromRemote($source, $user);
        } catch (CatalogSyncException) {
            // El error ya quedó registrado en la fuente (último resultado: «Falló»).
        }
    }
}
