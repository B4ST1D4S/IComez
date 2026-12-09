<?php

namespace App\Filament\Pages;

use App\Support\SystemStatus;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * «Estado del sistema» (ADR-002, Redis opcional): solo lectura para el administrador. Muestra el
 * motor de la cola, la caché y las sesiones, si Redis responde, los trabajos pendientes y fallidos
 * y la última sincronización. Cambiar a Redis se hace en la configuración del servidor (.env).
 */
class SystemStatusPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?string $navigationLabel = 'Estado del sistema';

    protected static ?string $title = 'Estado del sistema';

    protected static ?string $slug = 'estado-del-sistema';

    protected static ?int $navigationSort = 90;

    protected ?string $subheading = 'Solo lectura. Muestra cómo está funcionando la parte técnica de IComez; no cambia nada.';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('system.view') ?? false;
    }

    public function content(Schema $schema): Schema
    {
        $status = app(SystemStatus::class);
        $pending = $status->pendingJobs();
        $failed = $status->failedJobs();
        $stalled = $status->queueLooksStalled();
        $usesRedis = $status->usesRedis();
        $redisUp = $status->redisReachable();
        $lastSync = $status->lastCatalogSync();
        $lastFailure = $status->lastFailureAt();

        return $schema->components([
            Section::make('Motores')
                ->description('Hoy la cola y la caché usan la misma base de datos: un servicio menos y más económico. Para ventas en volumen se puede pasar a Redis.')
                ->columns(3)
                ->schema([
                    TextEntry::make('queue')->label('Cola de trabajos')->state(SystemStatus::driverLabel($status->queueDriver()))->badge()->color('primary'),
                    TextEntry::make('cache')->label('Caché y límites contra abuso')->state(SystemStatus::driverLabel($status->cacheDriver()))->badge()->color('primary'),
                    TextEntry::make('sessions')->label('Sesiones')->state(SystemStatus::driverLabel($status->sessionDriver()))->badge()->color('primary'),
                ]),

            Section::make('Redis')
                ->description($usesRedis ? 'En uso: si deja de responder, la tienda falla.' : 'Opcional: no está en uso. Su estado es solo informativo.')
                ->columns(2)
                ->schema([
                    TextEntry::make('redis_use')->label('¿Se usa?')->state($usesRedis ? 'Sí' : 'No, es opcional')->badge()->color($usesRedis ? 'primary' : 'gray'),
                    TextEntry::make('redis_up')->label('Conexión')
                        ->state($redisUp ? 'Responde' : 'No disponible')
                        ->badge()
                        ->color($redisUp ? 'success' : ($usesRedis ? 'danger' : 'gray')),
                ]),

            Section::make('Trabajos en segundo plano')
                ->description('Por ejemplo, la descarga de fotos de los catálogos. Los procesa la ventana de la cola (php artisan queue:work).')
                ->columns(3)
                ->schema([
                    TextEntry::make('pending')->label('Pendientes')
                        ->state($pending === null ? 'No se puede saber' : (string) $pending)
                        ->badge()
                        ->color($pending === null || $stalled ? 'danger' : ($pending > 0 ? 'warning' : 'success'))
                        ->helperText($stalled ? 'Hay trabajos esperando hace más de '.SystemStatus::STALLED_AFTER_MINUTES.' minutos: revisa que la cola esté corriendo.' : null),
                    TextEntry::make('failed')->label('Fallidos')->state((string) $failed)->badge()->color($failed > 0 ? 'danger' : 'success'),
                    TextEntry::make('last_failure')->label('Última falla')->state($lastFailure?->timezone('America/Bogota')->translatedFormat('j M Y, g:i a') ?? 'Ninguna'),
                ]),

            Section::make('Sincronización de catálogos')
                ->columns(2)
                ->schema([
                    TextEntry::make('last_sync')->label('Última sincronización')
                        ->state($lastSync?->started_at?->timezone('America/Bogota')->translatedFormat('j M Y, g:i a') ?? 'Nunca'),
                    TextEntry::make('last_sync_by')->label('Quién la hizo')
                        ->state($lastSync === null ? '—' : ($lastSync->user_id === null ? 'Automática' : 'Manual (desde el panel)')),
                ]),

            Section::make('Cómo pasar a Redis (para ventas en volumen)')
                ->collapsed()
                ->schema([
                    TextEntry::make('howto')->hiddenLabel()->state(implode("\n", [
                        '1. En el servidor, instala y enciende Redis.',
                        '2. En el archivo .env cambia QUEUE_CONNECTION=redis y CACHE_STORE=redis, y completa REDIS_HOST, REDIS_PORT y REDIS_PASSWORD.',
                        '3. Cambia el proceso de la cola por Horizon (php artisan horizon) y reinicia la aplicación.',
                        '4. Vuelve a esta página: Redis debe aparecer «En uso» y «Responde».',
                    ]))->extraAttributes(['style' => 'white-space: pre-line']),
                ]),
        ]);
    }
}
