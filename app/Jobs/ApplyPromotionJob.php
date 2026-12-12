<?php

namespace App\Jobs;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Catalog\ProductPromotions;
use App\Models\Product;
use App\Models\User;
use App\Support\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * «Poner en promoción» para selecciones grandes, en segundo plano (ADR-021): cientos de
 * productos en una sola petición superan el tiempo máximo del servidor.
 */
class ApplyPromotionJob implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 100;

    public int $timeout = 1800;

    public int $tries = 1;

    /** @param  list<int>  $productIds */
    public function __construct(
        public array $productIds,
        public string $percent,
        public ?string $startsAt,
        public ?string $endsAt,
        public int $userId,
    ) {
        $this->onQueue(CategorizeCatalogItemsJob::QUEUE);
    }

    public function handle(ProductPromotions $promotions, CurrentOrganization $organization): void
    {
        $user = User::query()->with('organization')->find($this->userId);

        if ($user === null) {
            return;
        }

        $organization->set($user->organization);
        Auth::setUser($user);

        try {
            foreach (array_chunk($this->productIds, self::CHUNK) as $chunk) {
                $promotions->apply(
                    Product::query()->whereKey($chunk)->get(),
                    $this->percent,
                    $this->startsAt !== null ? CarbonImmutable::parse($this->startsAt) : null,
                    $this->endsAt !== null ? CarbonImmutable::parse($this->endsAt) : null,
                    $user,
                );
            }
        } catch (CatalogRuleException $exception) {
            Log::info('Promoción en lote sin completar', ['user_id' => $this->userId, 'error' => $exception->getMessage()]);
        } finally {
            Auth::forgetUser();
            $organization->forget();
        }
    }
}
