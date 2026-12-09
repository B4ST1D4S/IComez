<?php

namespace App\Http\Middleware;

use App\Domain\Sellers\SellerReferrals;
use App\Models\User;
use App\Support\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cuenta las visitas a la tienda y guarda el enlace del vendedor (ADR-017).
 * - Una visita por visitante, página y día. La huella es diaria y anónima: no se
 *   guardan IP, sesión ni datos personales, y no se puede seguir a nadie entre días.
 * - No cuenta robots, ni al personal, ni a vendedores/proveedores/mensajeros con sesión.
 * - ?ref=código deja la atribución del vendedor por los días configurados.
 */
class TrackStoreVisit
{
    /** Páginas que se cuentan, por nombre de ruta. */
    private const PAGES = [
        'store.home' => 'home',
        'store.catalog' => 'catalog',
        'store.category' => 'category',
        'store.product' => 'product',
        'store.checkout' => 'checkout',
    ];

    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|preview|headless|lighthouse|curl|wget|python|monitor/i';

    public function __construct(private SellerReferrals $referrals) {}

    public function handle(Request $request, Closure $next): Response
    {
        $seller = $this->rememberReferral($request);
        $response = $next($request);

        try {
            $this->record($request, $response, $seller?->id);
        } catch (\Throwable $exception) {
            // Las estadísticas nunca deben tumbar la tienda.
            report($exception);
        }

        return $response;
    }

    /** Si llega ?ref= de un vendedor válido, lo guarda en una cookie (último enlace usado). */
    private function rememberReferral(Request $request): ?User
    {
        $code = $request->query('ref');

        if (is_string($code) && $code !== '' && ($seller = $this->referrals->findSeller($code)) !== null) {
            $days = (int) ($seller->organization->referral_days ?? 30);
            Cookie::queue(SellerReferrals::COOKIE, (string) $seller->referral_code, max(1, $days) * 24 * 60);

            return $seller;
        }

        return null;
    }

    private function record(Request $request, Response $response, ?int $sellerFromLink): void
    {
        $pageType = self::PAGES[(string) $request->route()?->getName()] ?? null;
        $organizationId = app(CurrentOrganization::class)->id();

        if ($pageType === null || $organizationId === null || ! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return;
        }

        if ($request->headers->has('X-Livewire') || in_array('prefetch', [$request->header('Purpose'), $request->header('Sec-Purpose')], true)) {
            return;
        }

        $agent = (string) $request->userAgent();
        $user = $request->user();

        if ($agent === '' || preg_match(self::BOTS, $agent) === 1 || ($user instanceof User && $user->portal() !== 'customer')) {
            return;
        }

        $sellerId = $sellerFromLink ?? $this->referrals->findSeller($request->cookie(SellerReferrals::COOKIE))?->id;
        $source = $request->query('utm_source');
        $referrer = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        DB::table('store_visits')->insertOrIgnore([
            'organization_id' => $organizationId,
            'visited_on' => now('America/Bogota')->toDateString(),
            'visitor_hash' => $this->visitorHash($request),
            'page_type' => $pageType,
            'path' => Str::limit('/'.ltrim($request->path(), '/'), 190, ''),
            'product_id' => $request->attributes->get('visit_product_id'),
            'seller_id' => $sellerId,
            'source' => Str::limit(is_string($source) && $source !== '' ? $source : ($referrer !== $request->getHost() ? (string) $referrer : ''), 60, '') ?: null,
            'is_mobile' => preg_match('/Mobile|Android|iPhone/i', $agent) === 1,
            'created_at' => now(),
        ]);
    }

    /** Huella del día: cambia cada día y no se puede revertir a la sesión ni a la persona. */
    private function visitorHash(Request $request): string
    {
        $seed = $request->hasSession() ? $request->session()->getId() : $request->ip().$request->userAgent();

        return substr(hash_hmac('sha256', $seed.'|'.now('America/Bogota')->toDateString(), (string) config('app.key')), 0, 32);
    }
}
