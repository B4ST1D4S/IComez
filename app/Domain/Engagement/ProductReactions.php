<?php

namespace App\Domain\Engagement;

use App\Models\Product;
use App\Models\ProductReaction;
use App\Models\User;
use App\Support\ShopperKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Me gusta» y «Guardar para después» (ADR-020). No toca precios, pedidos ni inventario:
 * solo registra la preferencia del cliente (o de su dispositivo, si no ha iniciado sesión).
 */
class ProductReactions
{
    /** Activa o quita la reacción. Devuelve si quedó activa. */
    public function toggle(Product $product, string $kind, string $ownerKey, ?User $user = null): bool
    {
        if (! in_array($kind, ProductReaction::KINDS, true)) {
            throw new \InvalidArgumentException('Reacción no válida.');
        }

        return DB::transaction(function () use ($product, $kind, $ownerKey, $user): bool {
            $existing = $this->query()
                ->where('product_id', $product->id)
                ->where('kind', $kind)
                ->where('owner_key', $ownerKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->delete();

                return false;
            }

            $reaction = new ProductReaction;
            $reaction->forceFill([
                'organization_id' => $product->organization_id,
                'product_id' => $product->id,
                'kind' => $kind,
                'owner_key' => $ownerKey,
                'user_id' => $user?->id,
            ])->save();

            return true;
        });
    }

    /**
     * Estado de varios productos para quien mira: si le gusta, si lo guardó y cuántos «me gusta» tiene.
     *
     * @param  list<int>  $productIds
     * @return array<int, array{like: bool, save: bool, likes: int}>
     */
    public function states(array $productIds, string $ownerKey): array
    {
        if ($productIds === []) {
            return [];
        }

        $likes = $this->query()
            ->whereIn('product_id', $productIds)
            ->where('kind', ProductReaction::LIKE)
            ->groupBy('product_id')
            ->selectRaw('product_id, count(*) as total')
            ->pluck('total', 'product_id');

        $mine = $this->query()
            ->whereIn('product_id', $productIds)
            ->where('owner_key', $ownerKey)
            ->get(['product_id', 'kind'])
            ->groupBy('product_id');

        $states = [];

        foreach ($productIds as $id) {
            $kinds = ($mine->get($id) ?? collect())->pluck('kind');
            $states[$id] = [
                'like' => $kinds->contains(ProductReaction::LIKE),
                'save' => $kinds->contains(ProductReaction::SAVE),
                'likes' => (int) ($likes[$id] ?? 0),
            ];
        }

        return $states;
    }

    /** @return Collection<int, int> ids de productos guardados, el más reciente primero */
    public function savedProductIds(string $ownerKey): Collection
    {
        return $this->query()
            ->where('owner_key', $ownerKey)
            ->where('kind', ProductReaction::SAVE)
            ->latest('id')
            ->pluck('product_id');
    }

    /** Al iniciar sesión, lo que el cliente marcó en su dispositivo pasa a su cuenta. */
    public function mergeDeviceIntoUser(string $deviceToken, User $user): int
    {
        $deviceKey = 'd:'.$deviceToken;
        $userKey = ShopperKey::forUser($user);

        return DB::transaction(function () use ($deviceKey, $userKey, $user): int {
            $moved = 0;

            foreach ($this->query()->where('owner_key', $deviceKey)->get() as $reaction) {
                $duplicate = $this->query()
                    ->where('product_id', $reaction->product_id)
                    ->where('kind', $reaction->kind)
                    ->where('owner_key', $userKey)
                    ->exists();

                if ($duplicate) {
                    $reaction->delete();

                    continue;
                }

                $reaction->forceFill(['owner_key' => $userKey, 'user_id' => $user->id])->save();
                $moved++;
            }

            return $moved;
        });
    }

    /**
     * Sin el filtro de organización: la tienda pública y el inicio de sesión pueden no tener
     * una organización activa en la sesión. Cada producto ya pertenece a la suya.
     *
     * @return Builder<ProductReaction>
     */
    private function query(): Builder
    {
        return ProductReaction::query()->withoutGlobalScopes();
    }
}
