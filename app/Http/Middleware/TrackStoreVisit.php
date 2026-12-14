<?php

namespace App\Http\Middleware;

use App\Domain\Sellers\SellerReferrals;
use App\Models\StoreEntry;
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
 * - store_visits: una fila por visitante, página y día (visitantes únicos y páginas por producto).
 * - store_entries: cada entrada a la tienda es una visita; si vuelve tras 30 minutos sin
 *   actividad cuenta otra. Así 3 entradas en el día suman 3.
 * La huella es diaria y anónima: no se guardan IP, sesión ni datos personales.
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

    /** Clave de sesión con la visita en curso. */
    private const ENTRY_KEY = 'store_entry';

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
        $source = Str::limit(is_string($source) && $source !== '' ? $source : ($referrer !== $request->getHost() ? (string) $referrer : ''), 60, '') ?: null;
        $path = Str::limit('/'.ltrim($request->path(), '/'), 190, '');
        $isMobile = preg_match('/Mobile|Android|iPhone/i', $agent) === 1;
        $hash = $this->visitorHash($request);

        DB::table('store_visits')->insertOrIgnore([
            'organization_id' => $organizationId,
            'visited_on' => now('America/Bogota')->toDateString(),
            'visitor_hash' => $hash,
            'page_type' => $pageType,
            'path' => $path,
            'product_id' => $request->attributes->get('visit_product_id'),
            'seller_id' => $sellerId,
            'source' => $source,
            'is_mobile' => $isMobile,
            'created_at' => now(),
        ]);

        $this->recordEntry($request, $organizationId, $hash, $path, $sellerId, $source, $isMobile);
    }

    /**
     * Cuenta la entrada: si la última página fue hace menos de 30 minutos suma a la misma
     * visita; si no, abre una nueva. La sesión solo guarda el número de la visita en curso.
     */
    private function recordEntry(Request $request, int $organizationId, string $hash, string $path, ?int $sellerId, ?string $source, bool $isMobile): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $session = $request->session();
        $current = $session->get(self::ENTRY_KEY);
        $now = now();

        if (is_array($current) && isset($current['id'], $current['org'], $current['at'])
            && $current['org'] === $organizationId
            && $now->getTimestamp() - (int) $current['at'] < StoreEntry::IDLE_MINUTES * 60) {
            $updated = DB::table('store_entries')->where('id', $current['id'])->update(array_filter([
                'pages' => DB::raw('pages + 1'),
                'last_seen_at' => $now,
                'seller_id' => $sellerId,
            ], fn ($value) => $value !== null));

            if ($updated > 0) {
                $session->put(self::ENTRY_KEY, ['id' => $current['id'], 'org' => $organizationId, 'at' => $now->getTimestamp()]);

                return;
            }
        }

        $id = DB::table('store_entries')->insertGetId([
            'organization_id' => $organizationId,
            'visited_on' => now('America/Bogota')->toDateString(),
            'visitor_hash' => $hash,
            'landing_path' => $path,
            'pages' => 1,
            'seller_id' => $sellerId,
            'source' => $source,
            'is_mobile' => $isMobile,
            'started_at' => $now,
            'last_seen_at' => $now,
        ]);

        $session->put(self::ENTRY_KEY, ['id' => $id, 'org' => $organizationId, 'at' => $now->getTimestamp()]);
    }

    /** Huella del día: cambia cada día y no se puede revertir a la sesión ni a la persona. */
    private function visitorHash(Request $request): string
    {
        $seed = $request->hasSession() ? $request->session()->getId() : $request->ip().$request->userAgent();

        return substr(hash_hmac('sha256', $seed.'|'.now('America/Bogota')->toDateString(), (string) config('app.key')), 0, 32);
    }
}
