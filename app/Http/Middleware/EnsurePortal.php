<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Store\AuthController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja entrar solo a usuarios activos del portal indicado (customer, seller, supplier).
 * Si es de otro portal, lo lleva al suyo.
 */
class EnsurePortal
{
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('store.login'));
        }

        if (! $user->is_active) {
            abort(403, 'Tu cuenta está desactivada.');
        }

        if ($user->portal() !== $portal) {
            return redirect(AuthController::homeFor($user));
        }

        return $next($request);
    }
}
