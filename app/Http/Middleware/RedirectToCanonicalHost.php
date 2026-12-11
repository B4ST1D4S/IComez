<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En producción, quien entra por otra dirección (p. ej. la técnica de Railway) pasa a la
 * dirección oficial (APP_URL, icomez.co). Así la sesión, el diseño y los enlaces son los
 * mismos para todos. Solo redirige lecturas (GET/HEAD) y nunca la ruta de salud /up, que
 * Railway consulta por su dirección interna.
 */
class RedirectToCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $canonical = self::canonicalHost();

        if ($canonical !== null
            && app()->isProduction()
            && $request->isMethodSafe()
            && strcasecmp($request->getHost(), $canonical) !== 0
            && ! $request->is('up')) {
            return redirect()->away(rtrim((string) config('app.url'), '/').$request->getRequestUri(), 301);
        }

        return $next($request);
    }

    /** Dominio de APP_URL, o null si no hay uno real (local). */
    public static function canonicalHost(): ?string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' && ! in_array($host, ['localhost', '127.0.0.1'], true) ? $host : null;
    }
}
