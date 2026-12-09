<?php

namespace App\Http\Controllers\Store;

use App\Domain\Sellers\SellerReferrals;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use App\Support\Storefront;
use Illuminate\Contracts\View\View;

/**
 * Ficha pública de producto. Solo productos visibles en la tienda (404 en otro caso).
 */
class ProductController extends Controller
{
    public function show(string $slug, Storefront $storefront): View
    {
        /** @var Product $product */
        $product = $storefront->productQuery()->where('slug', $slug)->with('category.parent')->firstOrFail();
        request()->attributes->set('visit_product_id', $product->id);
        $viewer = request()->user();

        $related = $product->category_id === null ? collect() : $storefront->productQuery()
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->inRandomOrder()
            ->limit(4)
            ->get();

        return view('store.product', [
            'product' => $product,
            'related' => $related,
            // Vendedor con sesión: su enlace para compartir este producto (ADR-017).
            'sellerLink' => $viewer instanceof User && $viewer->portal() === 'seller'
                ? app(SellerReferrals::class)->productLink($viewer, $product) : null,
        ]);
    }
}
