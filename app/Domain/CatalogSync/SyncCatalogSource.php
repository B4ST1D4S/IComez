<?php

namespace App\Domain\CatalogSync;

use App\Domain\Catalog\CatalogAutopilot;
use App\Models\CatalogSource;
use App\Models\CatalogSyncRun;
use App\Models\User;

/**
 * Punto único para sincronizar una fuente: desde su catálogo en línea o desde un archivo
 * JSON exportado del navegador. Si la sincronización falla, queda registrado en la fuente.
 */
class SyncCatalogSource
{
    public function __construct(
        private VercatalogoClient $client,
        private VercatalogoParser $parser,
        private TreintaClient $treinta,
        private CatalogSynchronizer $synchronizer,
        private CatalogAutopilot $autopilot,
    ) {}

    /** Sincroniza leyendo el catálogo en línea. $user = null cuando lo ejecuta el programador de tareas. */
    public function fromRemote(CatalogSource $source, ?User $user = null): SyncResult
    {
        $this->authorize($user);

        try {
            if ($source->provider === CatalogSource::PROVIDER_TREINTA) {
                // Treinta: lectura de páginas públicas, parcial (lo que no aparece no se marca agotado).
                // Tarda minutos: su avance se ve en «Catálogos conectados» (SyncProgress).
                try {
                    $this->treinta->onProgress = fn (array $state) => SyncProgress::put($source->id, $state);
                    $products = $this->treinta->fetch($source);
                    SyncProgress::put($source->id, ['phase' => SyncProgress::SAVING]);
                    $result = $this->synchronizer->sync($source, $products, isComplete: false, user: $user);
                    array_push($result->warnings, ...array_slice($this->treinta->warnings, 0, 5));

                    // Lectura rápida: los productos sin cambios no se abrieron; cada día se leen todas las fichas.
                    if ($this->treinta->fullRead) {
                        CatalogSource::query()->whereKey($source->id)->update(['last_full_read_at' => now()]);
                        $source->last_full_read_at = now();
                    }

                    return $this->runAutopilot($result);
                } finally {
                    SyncProgress::forget($source->id);
                }
            }

            // Vercatalogo: crear cientos de productos nuevos tarda; el avance se ve en «Catálogos conectados».
            try {
                $records = $this->client->fetch($source);
                SyncProgress::put($source->id, ['phase' => SyncProgress::SAVING]);

                return $this->runAutopilot($this->synchronizer->sync($source, $this->parseRecords($source, $records), user: $user));
            } finally {
                SyncProgress::forget($source->id);
            }
        } catch (CatalogSyncException $exception) {
            $this->recordFailure($source, $exception);

            throw $exception;
        }
    }

    /**
     * Sincroniza con el contenido de un archivo JSON (lista de productos de vercatalogo).
     * Un archivo puede ser parcial: por defecto no marca agotados los que no vienen.
     */
    public function fromJson(CatalogSource $source, string $json, User $user, bool $isComplete = false): SyncResult
    {
        $this->authorize($user);
        $data = json_decode($json, true);

        if (is_array($data) && ! array_is_list($data) && is_array($data['data'] ?? null)) {
            $data = $data['data'];
        }

        if (! is_array($data) || ! array_is_list($data)) {
            throw new CatalogSyncException('El archivo no es una lista de productos de vercatalogo en formato JSON.');
        }

        return $this->runAutopilot($this->synchronizer->sync($source, $this->parseRecords($source, $data), $isComplete, $user));
    }

    /**
     * Convierte los registros de vercatalogo. Si el catálogo trae productos pero ninguno con
     * precio, se detiene con un aviso claro en vez de sincronizar «0 productos» (que además
     * marcaría como agotado todo lo vinculado).
     *
     * @param  array<mixed>  $records
     * @return list<ExternalProduct>
     */
    private function parseRecords(CatalogSource $source, array $records): array
    {
        $products = $this->parser->parse($records, $source->price_field, $source->import_without_cost);

        if ($products === [] && $records !== [] && ! $source->import_without_cost) {
            throw new CatalogSyncException(sprintf(
                'El catálogo tiene %d productos, pero ninguno publica precio. Edita el catálogo y activa «Importar aunque no tenga precio»; llegarán con costo pendiente para pedírselo al proveedor.',
                count($records),
            ));
        }

        return $products;
    }

    /** Aplica las reglas automáticas sobre lo que cambió (ADR-018). */
    private function runAutopilot(SyncResult $result): SyncResult
    {
        $run = $result->runId !== null ? CatalogSyncRun::query()->find($result->runId) : null;

        if ($run !== null) {
            $result->autopilot = $this->autopilot->afterSync($run);
            $run->forceFill(['message' => $result->summary()])->save();
        }

        return $result;
    }

    private function authorize(?User $user): void
    {
        if ($user !== null && ! $user->can('catalog_sync.manage')) {
            throw new CatalogSyncException('No tienes permiso para sincronizar catálogos.');
        }
    }

    private function recordFailure(CatalogSource $source, CatalogSyncException $exception): void
    {
        $source->forceFill([
            'last_synced_at' => now(),
            'last_status' => 'failed',
            'last_message' => $exception->getMessage(),
        ])->save();
    }
}
