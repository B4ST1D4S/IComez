<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Support\Storefront;
use App\Support\StoreSections;
use Illuminate\Contracts\View\View;

/**
 * Página de inicio de la tienda, armada con las secciones que configura el
 * administrador en el panel (ADR-015): portada, banners, promociones, tendencia…
 */
class HomeController extends Controller
{
    public function __invoke(Storefront $storefront, StoreSections $sections): View
    {
        return view('store.home', [
            'sections' => $sections->forHome(),
            'categories' => $storefront->navigationCategories(),
            // Con temporada activa (p. ej. Juguetes), la portada muestra primero esos productos.
            // Lo agotado va al final: solo completa la portada si faltan disponibles (D-64).
            'heroProducts' => $storefront->availableFirst($storefront->seasonFirst($storefront->productQuery()->rankedFirst())->orderByDesc('is_featured')->latest('published_at')->limit(12)->get(), 4),
        ]);
    }
}
