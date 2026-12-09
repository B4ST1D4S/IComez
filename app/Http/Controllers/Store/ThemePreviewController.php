<?php

namespace App\Http\Controllers\Store;

use App\Domain\Storefront\StorefrontRuleException;
use App\Domain\Storefront\StoreThemes;
use App\Enums\StoreTheme;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Vista previa de un tema (ADR-019): solo para el personal con themes.preview y solo en
 * su sesión. La tienda publicada no cambia para nadie más.
 */
class ThemePreviewController extends Controller
{
    /** Páginas de la tienda que se pueden previsualizar. */
    private const PAGES = ['inicio', 'catalogo', 'producto'];

    public function start(Request $request, string $theme, StoreThemes $themes): RedirectResponse
    {
        $user = $request->user();
        $chosen = StoreTheme::tryFrom($theme);
        abort_unless($user instanceof User && $chosen !== null, 404);

        try {
            $themes->startPreview($chosen, $user);
        } catch (StorefrontRuleException) {
            abort(403);
        }

        return redirect()->to($this->target((string) $request->query('pagina', 'inicio')));
    }

    public function stop(StoreThemes $themes): RedirectResponse
    {
        $themes->stopPreview();

        return redirect()->route('store.home');
    }

    private function target(string $page): string
    {
        $page = in_array($page, self::PAGES, true) ? $page : 'inicio';

        if ($page === 'producto') {
            $product = Product::query()->visibleInStore()->latest('id')->first();

            return $product?->storeUrl() ?? route('store.catalog');
        }

        return $page === 'catalogo' ? route('store.catalog') : route('store.home');
    }
}
