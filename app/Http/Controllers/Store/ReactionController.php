<?php

namespace App\Http\Controllers\Store;

use App\Domain\Engagement\ProductReactions;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductReaction;
use App\Models\User;
use App\Support\ShopperKey;
use App\Support\SocialSettings;
use App\Support\Storefront;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Botones sociales de la tienda (ADR-020): «me gusta», «guardar» y la página de guardados.
 * Funciona con o sin cuenta; solo para productos publicados y botones encendidos en el panel.
 */
class ReactionController extends Controller
{
    private const MAX_IDS = 80;

    public function toggle(Request $request, int $product, ProductReactions $reactions, SocialSettings $settings, Storefront $storefront): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:'.implode(',', ProductReaction::KINDS)]]);
        abort_unless($settings->button($data['kind']), 403);

        $found = $storefront->productQuery()->find($product);
        abort_unless($found instanceof Product, 404);

        $user = $request->user();
        $on = $reactions->toggle($found, $data['kind'], ShopperKey::current(), $user instanceof User ? $user : null);
        $state = $reactions->states([$found->id], ShopperKey::current())[$found->id];

        return response()->json(['on' => $on] + $state);
    }

    public function states(Request $request, ProductReactions $reactions): JsonResponse
    {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn (string $id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->take(self::MAX_IDS)
            ->values()
            ->all();

        $key = ShopperKey::current();

        return response()->json([
            'states' => (object) $reactions->states($ids, $key),
            'saved' => $reactions->savedProductIds($key)->count(),
        ]);
    }

    public function saved(ProductReactions $reactions, Storefront $storefront): View
    {
        $ids = $reactions->savedProductIds(ShopperKey::current());
        $products = $ids->isEmpty()
            ? collect()
            : $storefront->productQuery()->whereIn('id', $ids)->get()->sortBy(fn (Product $product) => $ids->search($product->id))->values();

        return view('store.saved', ['products' => $products]);
    }
}
