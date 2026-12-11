<?php

use App\Http\Middleware\EnsurePortal;
use App\Http\Middleware\RedirectToCanonicalHost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['portal' => EnsurePortal::class]);
        // En la nube (Railway) el tráfico llega por un proxy con HTTPS; sin esto los enlaces saldrían en http.
        $middleware->trustProxies(at: '*');
        // En producción todo se sirve por la dirección oficial (APP_URL): la de Railway redirige a icomez.co.
        $middleware->append(RedirectToCanonicalHost::class);
        // Visitantes sin sesión van al ingreso de la tienda (el panel tiene el suyo propio).
        $middleware->redirectGuestsTo(fn () => route('store.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
