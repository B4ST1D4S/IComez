<?php

namespace App\Jobs;

use App\Domain\Catalog\Actions\ApplyMarginTiers;
use App\Domain\Catalog\CatalogRuleException;
use App\Models\Product;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * «Ganancia por rangos de costo» para selecciones grandes, en segundo plano: cientos de
 * productos en una sola petición superan el tiempo máximo del servidor. Cada producto va en
 * su propia transacción, así que lo hecho no se pierde si uno falla.
 */
class ApplyMarginTiersJob implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 100;

    public int $timeout = 1800;

    public int $tries = 1;

    /**
     * @param  list<int>  $productIds
     * @param  list<array{from: int, percent: string}>  $tiers
     */
    public function __construct(
        public array $productIds,
        public array $tiers,
        public int $userId,
        public bool $protectSteps = true,
        public bool $publish = false,
    ) {
        $this->onQueue(CategorizeCatalogItemsJob::QUEUE);
    }

    public function handle(ApplyMarginTiers $applyTiers, CurrentOrganization $organization): void
    {
        $user = User::query()->with('organization')->find($this->userId);

        if ($user === null) {
            return;
        }

        $organization->set($user->organization);
        Auth::setUser($user);
        $failed = [];

        try {
            foreach (array_chunk($this->productIds, self::CHUNK) as $chunk) {
                $result = $applyTiers->handle(Product::query()->whereKey($chunk)->get(), $this->tiers, $user, $this->protectSteps, $this->publish);
                $failed = [...$failed, ...$result['failed']];
            }
        } catch (CatalogRuleException $exception) {
            $failed[] = $exception->getMessage();
        } finally {
            Auth::forgetUser();
            $organization->forget();
        }

        if ($failed !== []) {
            Log::info('Ganancia por rangos: productos que no se pudieron completar', ['user_id' => $this->userId, 'failed' => array_slice($failed, 0, 50)]);
        }
    }
}
