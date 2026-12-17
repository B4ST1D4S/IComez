<?php

namespace App\Domain\Catalog\Actions;

use App\Models\Category;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Orden de la vitrina (D-53): el administrador escribe palabras en el orden que quiere
 * («go kart, consola, airpods…») y los productos publicados cuyo nombre o referencia las
 * contienen salen primero en la tienda, en ese orden (puesto 1, 2, 3…). Dentro de una
 * misma palabra van primero los destacados y luego los más recientes.
 *
 * Por defecto la lista nueva reemplaza la anterior. Con categoría, solo se buscan productos
 * de esa categoría (y sus subcategorías); el resto conserva su puesto.
 */
class PrioritizeProducts
{
    /** Máximo de productos con puesto (el resto sigue el orden de siempre). */
    public const MAX_RANKED = 500;

    public function __construct(private Storefront $storefront) {}

    /**
     * @param  list<string>  $keywords
     * @return array<string, int> Productos encontrados por palabra, en el orden recibido
     */
    public function handle(array $keywords, User $user, ?Category $category = null, bool $replace = true): array
    {
        abort_unless($user->can('products.update'), 403);

        $keywords = array_values(array_unique(array_filter(array_map(fn (string $word) => trim(mb_strtolower($word)), $keywords), fn (string $word) => $word !== '')));
        $found = [];

        DB::transaction(function () use ($keywords, $category, $replace, &$found): void {
            if ($replace) {
                $this->scope($category)->whereNotNull('store_rank')->toBase()->update(['store_rank' => null]);
            }

            $rank = $replace ? 0 : (int) Product::query()->max('store_rank');
            $ranked = [];

            foreach ($keywords as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $ids = $this->scope($category)
                    ->visibleInStore()
                    ->whereNotIn('id', $ranked)
                    ->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('reference', 'ilike', $like))
                    ->orderByDesc('is_featured')->latest('published_at')->orderBy('id')
                    ->limit(max(0, self::MAX_RANKED - $rank))
                    ->pluck('id');

                foreach ($ids as $id) {
                    Product::query()->whereKey($id)->toBase()->update(['store_rank' => ++$rank]);
                    $ranked[] = $id;
                }

                $found[$word] = $ids->count();
            }

            $organization = Organization::query()->findOrFail(app(CurrentOrganization::class)->id());
            $organization->forceFill(['store_priority_keywords' => $keywords])->save();
        });

        return $found;
    }

    /** Quita el orden de la vitrina: todo vuelve al orden de siempre. */
    public function clear(User $user): int
    {
        abort_unless($user->can('products.update'), 403);

        return DB::transaction(function (): int {
            $cleared = Product::query()->whereNotNull('store_rank')->toBase()->update(['store_rank' => null]);
            Organization::query()->whereKey(app(CurrentOrganization::class)->id())->update(['store_priority_keywords' => null]);

            return $cleared;
        });
    }

    /** @return Builder<Product> */
    private function scope(?Category $category): Builder
    {
        $query = Product::query();

        return $category === null ? $query : $query->whereIn('category_id', $this->storefront->categoryTreeIds($category));
    }
}
