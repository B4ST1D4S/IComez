<?php

namespace App\Http\Controllers\Store;

use App\Domain\Orders\CheckoutData;
use App\Http\Controllers\Controller;
use App\Models\SellerApplication;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Formulario público «Quiero vender con IComez». Queda «Por revisar» hasta que un
 * administrador la apruebe en el panel (ADR-011).
 */
class SellerApplicationController extends Controller
{
    public function create(): View
    {
        return view('store.seller-application');
    }

    public function store(Request $request): RedirectResponse
    {
        $key = 'seller-application:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages(['email' => 'Ya recibimos tus solicitudes. Te contactaremos pronto.']);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:160'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (CheckoutData::normalizePhone((string) $value) === null) {
                    $fail('Escribe un celular colombiano válido de 10 dígitos.');
                }
            }],
            'city' => ['nullable', 'string', 'max:80'],
            'document_number' => ['nullable', 'string', 'max:20'],
            'sales_channels' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:1000'],
            'accepts_policy' => ['accepted'],
            'website' => ['max:0'],
        ], [
            'name.required' => 'Escribe tu nombre.',
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'Revisa el correo.',
            'phone.required' => 'Escribe tu celular.',
            'accepts_policy.accepted' => 'Necesitamos tu autorización para revisar tu solicitud.',
            'website.max' => 'No pudimos enviar la solicitud.',
        ]);

        $email = mb_strtolower(trim($data['email']));

        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Ese correo ya tiene una cuenta en IComez. Escríbenos por WhatsApp para activarte como vendedor.']);
        }

        RateLimiter::hit($key, 3600);

        $application = new SellerApplication([
            'name' => trim($data['name']),
            'email' => $email,
            'phone' => (string) CheckoutData::normalizePhone($data['phone']),
            'city' => $data['city'] ?? null,
            'document_number' => $data['document_number'] ?? null,
            'sales_channels' => $data['sales_channels'] ?? null,
            'message' => $data['message'] ?? null,
        ]);
        $application->forceFill([
            'data_consent_at' => now(),
            'data_consent_version' => config('icomez.privacy_policy_version'),
            'ip_address' => $request->ip(),
        ])->save();

        return redirect()->route('store.seller-application')
            ->with('status', '¡Recibimos tu solicitud! La revisamos y te contactamos por WhatsApp o correo.');
    }
}
