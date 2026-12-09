<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\StoreAppearance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Guarda en la cuenta la apariencia que eligió el usuario en la tienda (ADR-015):
 * paleta (solo entre las que habilitó el administrador) y modo claro/oscuro/automático.
 */
class AppearanceController extends Controller
{
    public function __invoke(Request $request, StoreAppearance $appearance): JsonResponse
    {
        $data = $request->validate([
            'palette' => ['nullable', 'string', 'max:30'],
            'mode' => ['nullable', 'string', 'in:'.implode(',', StoreAppearance::MODES)],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $appearance->save($user, $data['palette'] ?? null, $data['mode'] ?? null);

        return response()->json([
            'palette' => $appearance->paletteFor($user)->value,
            'mode' => $appearance->modeFor($user),
        ]);
    }
}
