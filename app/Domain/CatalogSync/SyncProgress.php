<?php

namespace App\Domain\CatalogSync;

use App\Support\SystemStatus;
use Illuminate\Support\Facades\Cache;

/**
 * Avance de una sincronización en segundo plano (Treinta tarda minutos), para mostrarlo en
 * «Catálogos conectados»: en cola → buscando productos → leyendo fichas → guardando. Vive en
 * la caché (no es dato de negocio) y se borra al terminar.
 */
final class SyncProgress
{
    public const QUEUED = 'queued';

    public const LISTING = 'listing';

    public const DETAILS = 'details';

    public const SAVING = 'saving';

    /** Minutos en cola sin arrancar para avisar que la cola de trabajos no está corriendo. */
    public const STALLED_QUEUE_MINUTES = 2;

    private static function key(int $sourceId): string
    {
        return 'catalog-sync-progress:'.$sourceId;
    }

    /** @param array{phase: string, done?: int, total?: int, found?: int} $state */
    public static function put(int $sourceId, array $state): void
    {
        $previous = self::get($sourceId);

        Cache::put(self::key($sourceId), [
            ...$state,
            'queued_at' => $previous['queued_at'] ?? now()->getTimestamp(),
            'updated_at' => now()->getTimestamp(),
        ], now()->addHours(2));
    }

    /** @return array{phase: string, done?: int, total?: int, found?: int, queued_at: int, updated_at: int}|null */
    public static function get(int $sourceId): ?array
    {
        $state = Cache::get(self::key($sourceId));

        return is_array($state) ? $state : null;
    }

    public static function forget(int $sourceId): void
    {
        Cache::forget(self::key($sourceId));
    }

    /** Porcentaje aproximado: buscar productos = 0–30 %, leer fichas = 30–95 %, guardar = 95 %. */
    public static function percent(array $state): int
    {
        $done = (int) ($state['done'] ?? 0);
        $total = max(1, (int) ($state['total'] ?? 1));

        return match ($state['phase']) {
            self::LISTING => (int) floor(30 * min($done, $total) / $total),
            self::DETAILS => 30 + (int) floor(65 * min($done, $total) / $total),
            self::SAVING => 95,
            default => 0,
        };
    }

    /** Texto para la pantalla, por ejemplo «En curso · 62 % · leyendo fichas 210 de 430». */
    public static function label(array $state): string
    {
        $done = (int) ($state['done'] ?? 0);
        $total = (int) ($state['total'] ?? 0);

        if ($state['phase'] === self::QUEUED) {
            $waiting = now()->getTimestamp() - (int) $state['queued_at'];

            return $waiting > self::STALLED_QUEUE_MINUTES * 60
                ? 'En cola hace '.(int) ceil($waiting / 60).' min: la cola de trabajos no está corriendo. '.SystemStatus::queueFixHint()
                : 'En cola: empieza en unos segundos…';
        }

        $step = match ($state['phase']) {
            self::LISTING => 'buscando productos · '.(int) ($state['found'] ?? 0).' encontrados (categoría '.$done.' de '.$total.')',
            self::DETAILS => 'leyendo fichas '.$done.' de '.$total,
            self::SAVING => 'guardando productos y novedades',
            default => '',
        };

        return 'En curso · '.self::percent($state).' % · '.$step;
    }
}
