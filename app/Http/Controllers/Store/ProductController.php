<?php

namespace App\Http\Controllers\Store;

use App\Domain\Sellers\SellerReferrals;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use App\Support\Storefront;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Ficha pública de producto. Solo productos visibles en la tienda (404 en otro caso).
 * El enlace de un producto repetido que se unió a otro redirige al que quedó (D-35).
 */
class ProductController extends Controller
{
    public function show(string $slug, Storefront $storefront): View|RedirectResponse
    {
        /** @var ?Product $product */
        $product = $storefront->productQuery()->where('slug', $slug)->with('category.parent')->first();

        if ($product === null) {
            $merged = $this->mergedTarget($slug, $storefront);

            abort_if($merged === null, 404);

            return redirect()->to($merged->storeUrl().(request()->getQueryString() ? '?'.request()->getQueryString() : ''), 301);
        }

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

    /** Producto visible al que se unió el repetido (sigue la cadena si se unió varias veces). */
    private function mergedTarget(string $slug, Storefront $storefront): ?Product
    {
        $mergedInto = Product::query()->withTrashed()->where('slug', $slug)->value('merged_into_id');

        for ($hops = 0; $mergedInto !== null && $hops < 5; $hops++) {
            $target = $storefront->productQuery()->whereKey($mergedInto)->first();

            if ($target !== null) {
                return $target;
            }

            $mergedInto = Product::query()->withTrashed()->whereKey($mergedInto)->value('merged_into_id');
        }

        return null;
    }
}
