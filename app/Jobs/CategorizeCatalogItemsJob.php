<?php

namespace App\Jobs;

use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\CategorizeCatalogItems;
use App\Models\CatalogSourceItem;
use App\Models\Category;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Asigna categoría (e importa) a una selección grande de productos del proveedor en segundo
 * plano: cientos de productos en una sola petición superan el tiempo máximo del servidor.
 * Trabaja por tandas, cada una en su propia transacción, para que lo hecho no se pierda si
 * algo falla a mitad.
 */
class CategorizeCatalogItemsJob implements ShouldQueue
{
    use Queueable;

    /** Va en la fila prioritaria: lo que pide una persona no espera detrás de cientos de fotos. */
    public const QUEUE = 'priority';

    /** Productos por tanda (cada tanda es una transacción). */
    public const CHUNK = 50;

    public int $timeout = 1800;

    public int $tries = 1;

    /** Marca «trabajando» de la organización: la pantalla de sincronización se refresca seguido mientras exista (D-62). */
    public static function runningKey(int $organizationId): string
    {
        return 'catalog-categorize-running:'.$organizationId;
    }

    public static function markRunning(int $organizationId): void
    {
        Cache::put(self::runningKey($organizationId), true, now()->addMinutes(30));
    }

    public static function isRunning(int $organizationId): bool
    {
        return Cache::has(self::runningKey($organizationId));
    }

    /** @param list<int> $itemIds */
    public function __construct(
        public array $itemIds,
        public int $categoryId,
        public int $userId,
        public bool $remember = false,
        public bool $autoPublish = false,
    ) {
        $this->onQueue(self::QUEUE);
    }

    public function handle(CategorizeCatalogItems $categorize, CurrentOrganization $organization): void
    {
        $user = User::query()->with('organization')->find($this->userId);

        if ($user === null) {
            return;
        }

        $organization->set($user->organization);
        Auth::setUser($user);

        try {
            $category = Category::query()->find($this->categoryId);

            if ($category === null) {
                return;
            }

            foreach (array_chunk($this->itemIds, self::CHUNK) as $chunk) {
                $items = CatalogSourceItem::query()->whereKey($chunk)->get();
                $categorize->handle($items, $category, $user, $this->remember, $this->autoPublish);
            }
        } catch (CatalogSyncException $exception) {
            Log::warning('No se pudo asignar la categoría en segundo plano: '.$exception->getMessage(), ['category_id' => $this->categoryId]);
        } finally {
            Cache::forget(self::runningKey($user->organization_id));
            Auth::forgetUser();
            $organization->forget();
        }
    }
}
