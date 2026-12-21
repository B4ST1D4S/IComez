<?php

namespace App\Http\Controllers\Store;

use App\Domain\Bonuses\CustomerBonuses;
use App\Http\Controllers\Controller;
use App\Models\CatalogSource;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * «Mi cuenta» del cliente y portal de proveedor (ADR-011). El del vendedor está en
 * SellerPortalController (ADR-017).
 * Los portales completos llegan en sus fases; por ahora muestran lo esencial.
 */
class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $user = $this->user($request);

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->withCount('items')
            ->latest('placed_at')
            ->limit(30)
            ->get();

        return view('store.account', [
            'user' => $user,
            'customer' => $user->customer,
            'orders' => $orders,
            'bonuses' => app(CustomerBonuses::class)->usableFor($user->customer_id),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'accepts_marketing' => ['nullable', 'boolean'],
        ], ['name.required' => 'Escribe tu nombre.']);

        $user->update(['name' => trim($data['name'])]);
        $user->customer?->forceFill([
            'marketing_consent_at' => $request->boolean('accepts_marketing') ? ($user->customer->marketing_consent_at ?? now()) : null,
        ])->save();

        return back()->with('status', 'Datos actualizados.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'La contraseña actual no es correcta.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $user->forceFill(['password' => Hash::make((string) $request->input('password'))])->save();

        return back()->with('status', 'Contraseña actualizada.');
    }

    public function supplierPortal(Request $request): View
    {
        $user = $this->user($request);
        $source = CatalogSource::query()->where('supplier_id', $user->supplier_id)->latest('last_synced_at')->first();

        return view('store.portal', [
            'user' => $user,
            'portal' => 'supplier',
            'stats' => [
                'Tus productos publicados en IComez' => Product::query()->visibleInStore()
                    ->whereHas('offers', fn ($query) => $query->where('supplier_offers.supplier_id', $user->supplier_id))->count(),
                'Última actualización de tu catálogo' => $source?->last_synced_at?->timezone('America/Bogota')->format('d/m/Y g:i a') ?? 'Sin sincronizar',
            ],
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
