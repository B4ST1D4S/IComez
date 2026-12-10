<?php

namespace App\Support;

use App\Models\CatalogSyncRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Estado técnico del sistema para el administrador (ADR-002, Redis opcional). Solo lectura:
 * qué motor usan la cola, la caché y las sesiones, si Redis responde, cuántos trabajos esperan
 * o fallaron y cuándo corrió la última sincronización de catálogos. Cambiar a Redis es una
 * configuración del servidor (.env), no del panel, para no dejar la tienda caída con un clic.
 */
final class SystemStatus
{
    /** Minutos que puede esperar el trabajo más antiguo antes de avisar que la cola está detenida. */
    public const STALLED_AFTER_MINUTES = 5;

    /** Señal que deja el procesador de la cola mientras está vivo (ver {@see self::recordQueueHeartbeat()}). */
    public const HEARTBEAT_KEY = 'icomez:queue-heartbeat';

    private const HEARTBEAT_EVERY_SECONDS = 30;

    private static int $lastHeartbeat = 0;

    /** Segundos máximos para comprobar que Redis responde (no debe demorar la página). */
    private const REDIS_TIMEOUT_SECONDS = 1.0;

    /** Nombre legible del motor configurado. */
    public static function driverLabel(?string $driver): string
    {
        return match ($driver) {
            'database' => 'Base de datos (PostgreSQL)',
            'redis' => 'Redis',
            'sync' => 'Inmediata (sin cola)',
            'array' => 'Memoria (solo pruebas)',
            'file' => 'Archivos',
            default => (string) $driver,
        };
    }

    public function queueDriver(): string
    {
        return (string) config('queue.connections.'.config('queue.default').'.driver', config('queue.default'));
    }

    public function cacheDriver(): string
    {
        return (string) config('cache.stores.'.config('cache.default').'.driver', config('cache.default'));
    }

    public function sessionDriver(): string
    {
        return (string) config('session.driver');
    }

    /** Se usa Redis en alguna pieza (cola, caché o sesiones). */
    public function usesRedis(): bool
    {
        return in_array('redis', [$this->queueDriver(), $this->cacheDriver(), $this->sessionDriver()], true);
    }

    /** Redis acepta conexiones en su puerto (prueba rápida, sin depender de que esté en uso). */
    public function redisReachable(): bool
    {
        $host = (string) config('database.redis.default.host', '127.0.0.1');
        $port = (int) config('database.redis.default.port', 6379);

        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, self::REDIS_TIMEOUT_SECONDS);

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }

    /** Trabajos esperando en la cola; null si no se puede saber (por ejemplo, Redis caído). */
    public function pendingJobs(): ?int
    {
        try {
            return match ($this->queueDriver()) {
                'database' => DB::table((string) config('queue.connections.database.table', 'jobs'))->count(),
                'redis' => $this->redisReachable() ? Queue::size() : null,
                default => 0,
            };
        } catch (Throwable) {
            return null;
        }
    }

    /** Desde cuándo espera el trabajo más antiguo sin tomar (solo con la cola en la base de datos). */
    public function oldestPendingSince(): ?CarbonInterface
    {
        if ($this->queueDriver() !== 'database') {
            return null;
        }

        // Solo los que nadie ha tomado: uno en curso (por ejemplo, una sincronización larga) no es una cola detenida.
        $createdAt = DB::table((string) config('queue.connections.database.table', 'jobs'))->whereNull('reserved_at')->min('created_at');

        return $createdAt === null ? null : now()->setTimestamp((int) $createdAt);
    }

    /** La cola tiene trabajos viejos sin procesar: probablemente el proceso de la cola no está corriendo. */
    public function queueLooksStalled(): bool
    {
        $oldest = $this->oldestPendingSince();

        return $oldest !== null
            && $oldest->lt(now()->subMinutes(self::STALLED_AFTER_MINUTES))
            && ! $this->queueWorkerAlive();
    }

    /**
     * El procesador de la cola dio señales de vida hace poco, o tiene un trabajo en curso (una sincronización
     * larga puede tardar hasta 30 min sin volver a dar señal). Con muchas tareas acumuladas la más antigua
     * puede llevar rato esperando aunque la cola esté avanzando: eso no es una cola detenida.
     */
    public function queueWorkerAlive(): bool
    {
        $heartbeat = (int) Cache::get(self::HEARTBEAT_KEY, 0);

        if ($heartbeat >= now()->subMinutes(self::STALLED_AFTER_MINUTES)->getTimestamp()) {
            return true;
        }

        if ($this->queueDriver() !== 'database') {
            return false;
        }

        $retryAfter = (int) config('queue.connections.database.retry_after', 90);

        return DB::table((string) config('queue.connections.database.table', 'jobs'))
            ->where('reserved_at', '>=', now()->subSeconds($retryAfter)->getTimestamp())
            ->exists();
    }

    /** Lo llama el procesador de la cola en cada vuelta; escribe como máximo cada 30 s. */
    public static function recordQueueHeartbeat(): void
    {
        $now = time();

        if ($now - self::$lastHeartbeat < self::HEARTBEAT_EVERY_SECONDS) {
            return;
        }

        self::$lastHeartbeat = $now;

        try {
            Cache::put(self::HEARTBEAT_KEY, $now, now()->addDay());
        } catch (Throwable) {
            // Sin caché no hay señal; el aviso usará los trabajos en curso.
        }
    }

    /**
     * Qué hacer cuando la cola parece detenida. En local hay que abrir la ventana de la cola;
     * en la nube la cola corre dentro del servidor (start-container.sh) y se reinicia sola.
     */
    public static function queueFixHint(): string
    {
        return app()->isProduction()
            ? 'La cola corre dentro del servidor y se reinicia sola. Si el aviso sigue más de 10 minutos, revisa los registros (Deploy Logs) del servicio IComez en Railway o vuelve a desplegarlo.'
            : 'Abre la ventana de la cola ejecutando c:\proyect\tools\iniciar-icomez.ps1 desde tu PowerShell y déjala abierta.';
    }

    public function failedJobs(): int
    {
        return DB::table((string) config('queue.failed.table', 'failed_jobs'))->count();
    }

    public function lastFailureAt(): ?CarbonInterface
    {
        $failedAt = DB::table((string) config('queue.failed.table', 'failed_jobs'))->max('failed_at');

        return $failedAt === null ? null : now()->parse((string) $failedAt);
    }

    public function lastCatalogSync(): ?CatalogSyncRun
    {
        return CatalogSyncRun::query()->latest('started_at')->first();
    }
}
