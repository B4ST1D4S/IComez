<?php

namespace App\Http\Controllers\Store;

use App\Domain\Analytics\Period;
use App\Domain\Orders\CheckoutData;
use App\Domain\Sellers\Actions\UpdateSellerProfile;
use App\Domain\Sellers\SellerDashboard;
use App\Domain\Sellers\SellerReferrals;
use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Spreadsheet;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal del vendedor (ADR-017): su enlace para compartir, sus ventas, su lugar en el
 * ranking, sus comisiones y sus pedidos.
 */
class SellerPortalController extends Controller
{
    /** Periodos que puede elegir el vendedor. */
    private const PERIODS = ['this_month', 'last_month', '7d', '30d', '90d', 'year'];

    public function show(Request $request, SellerDashboard $dashboard, SellerReferrals $referrals): View|RedirectResponse
    {
        $seller = $this->seller($request);

        // Al aprobarlo, lo primero es completar sus datos (documento, celulares y dirección).
        if (! UpdateSellerProfile::isComplete($seller)) {
            return redirect()->route('store.seller-portal.profile');
        }
        $key = in_array($request->query('periodo'), self::PERIODS, true) ? (string) $request->query('periodo') : 'this_month';
        $period = Period::fromKey($key);

        return view('store.seller-portal', [
            'user' => $seller,
            'periodKey' => $key,
            'periods' => array_intersect_key(Period::OPTIONS, array_flip(self::PERIODS)),
            'period' => $period,
            'overview' => $dashboard->overview($seller, $period),
            'orders' => $dashboard->orders($seller),
            'products' => $dashboard->productsToShare(),
            'referrals' => $referrals,
        ]);
    }

    public function export(Request $request, SellerDashboard $dashboard): StreamedResponse
    {
        $seller = $this->seller($request);

        $rows = (function () use ($dashboard, $seller) {
            foreach ($dashboard->orders($seller, 2000) as $order) {
                yield [
                    $order->code,
                    $order->placed_at->timezone('America/Bogota')->format('Y-m-d'),
                    SellerDashboard::customerFirstName($order),
                    $order->shipping_zone_name,
                    $order->status->getLabel(),
                    $order->subtotal - $order->discount_total,
                    $order->commission?->rate,
                    $order->commission?->amount,
                    $order->commission?->status->getLabel(),
                    $order->commission?->paid_at?->timezone('America/Bogota')->format('Y-m-d'),
                ];
            }
        })();

        return Spreadsheet::download('mis-ventas', ['Pedido', 'Fecha', 'Cliente', 'Zona', 'Estado', 'Productos', '% comisión', 'Comisión', 'Estado comisión', 'Pagada el'], $rows);
    }

    /** «Mis datos»: obligatorio la primera vez; luego puede actualizarlos cuando quiera. */
    public function profile(Request $request): View
    {
        $seller = $this->seller($request);

        return view('store.seller-profile', [
            'user' => $seller,
            'documentTypes' => DocumentType::cases(),
            'isFirstTime' => ! UpdateSellerProfile::isComplete($seller),
        ]);
    }

    public function updateProfile(Request $request, UpdateSellerProfile $update): RedirectResponse
    {
        $seller = $this->seller($request);
        $phone = function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && CheckoutData::normalizePhone((string) $value) === null) {
                $fail('Escribe un celular colombiano válido de 10 dígitos.');
            }
        };

        /** @var array{document_type: string, document_number: string, email: string, phone: string, phone_secondary?: ?string, address: string} $data */
        $data = $request->validate([
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'document_number' => ['required', 'string', 'regex:/^[0-9A-Za-z.\-\s]{5,20}$/'],
            'email' => ['required', 'string', 'email:rfc', 'max:160', Rule::unique('users', 'email')->ignore($seller->id)],
            'phone' => ['required', 'string', 'max:20', $phone],
            'phone_secondary' => ['nullable', 'string', 'max:20', $phone],
            'address' => ['required', 'string', 'min:5', 'max:200'],
        ], [
            'document_type.required' => 'Elige el tipo de documento.',
            'document_number.required' => 'Escribe tu número de documento.',
            'document_number.regex' => 'Revisa el número de documento.',
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'Revisa el correo.',
            'email.unique' => 'Ese correo ya lo usa otra cuenta.',
            'phone.required' => 'Escribe tu celular.',
            'address.required' => 'Escribe tu dirección.',
            'address.min' => 'Escribe la dirección completa.',
        ]);

        $isFirstTime = ! UpdateSellerProfile::isComplete($seller);
        $update->handle($seller, $data);

        return $isFirstTime
            ? redirect()->route('store.seller-portal')->with('status', '¡Listo! Ya puedes compartir tu enlace y empezar a vender.')
            : redirect()->route('store.seller-portal.profile')->with('status', 'Guardamos tus datos.');
    }

    private function seller(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
