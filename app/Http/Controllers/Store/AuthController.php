<?php

namespace App\Http\Controllers\Store;

use App\Domain\Access\AccessRuleException;
use App\Domain\Access\Actions\RegisterCustomer;
use App\Domain\Orders\CheckoutData;
use App\Http\Controllers\Controller;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Ingreso único de la tienda (ADR-011). Cada quien va a su portal. El personal de IComez
 * también puede entrar aquí, pero la sesión solo se abre después de validar su código de
 * dos pasos (en esta misma página); luego va directo al panel.
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Clave de sesión del ingreso del personal que espera el código de dos pasos. */
    private const PENDING_MFA = 'store.pending_mfa';

    public function showLogin(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        return $user instanceof User ? redirect(self::homeFor($user)) : view('store.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:160'],
            'password' => ['required', 'string', 'max:200'],
        ], [
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'Revisa el correo.',
            'password.required' => 'Escribe tu contraseña.',
        ]);

        $key = 'store-login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['email' => 'Demasiados intentos. Espera '.RateLimiter::availableIn($key).' segundos.']);
        }

        $credentials['email'] = Str::lower($credentials['email']);

        if (! Auth::validate($credentials)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => 'El correo o la contraseña no coinciden.']);
        }

        RateLimiter::clear($key);

        /** @var User $user */
        $user = User::query()->where('email', $credentials['email'])->firstOrFail();

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Tu cuenta está desactivada. Escríbenos por WhatsApp.']);
        }

        // Personal con verificación en dos pasos: la contraseña ya es válida, pero la sesión
        // NO se abre hasta que confirme el código (aquí mismo, sin volver a escribir los datos).
        if ($user->isStaff() && $this->appAuthentication()->isEnabled($user)) {
            $request->session()->put(self::PENDING_MFA, [
                'user_id' => $user->id,
                'remember' => $request->boolean('remember'),
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]);

            return redirect()->route('store.login.mfa');
        }

        // Personal sin verificación configurada: el panel le exige configurarla al entrar.
        return $this->completeLogin($request, $user, $request->boolean('remember'));
    }

    public function showMfa(Request $request): View|RedirectResponse
    {
        return $this->pendingMfaUser($request) === null
            ? redirect()->route('store.login')
            : view('store.auth.mfa');
    }

    public function verifyMfa(Request $request): RedirectResponse
    {
        $user = $this->pendingMfaUser($request);

        if ($user === null) {
            return redirect()->route('store.login')->withErrors(['email' => 'La verificación venció. Ingresa de nuevo.']);
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        $key = 'store-mfa:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['code' => 'Demasiados intentos. Espera '.RateLimiter::availableIn($key).' segundos.']);
        }

        $provider = $this->appAuthentication();
        $code = preg_replace('/\D+/', '', (string) ($data['code'] ?? '')) ?? '';
        $recovery = trim((string) ($data['recovery_code'] ?? ''));

        $valid = match (true) {
            $code !== '' => $provider->verifyCode($code, $provider->getSecret($user), shouldPreventCodeReuse: true),
            $recovery !== '' => $provider->verifyRecoveryCode($recovery, $user),
            default => false,
        };

        if (! $valid) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['code' => 'El código no es válido. Revisa tu app de autenticación.']);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull(self::PENDING_MFA.'.remember', false);
        $request->session()->forget(self::PENDING_MFA);

        return $this->completeLogin($request, $user, $remember);
    }

    private function completeLogin(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return $user->isStaff()
            ? redirect()->route('filament.admin.pages.dashboard')
            : redirect()->intended(self::homeFor($user));
    }

    private function pendingMfaUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING_MFA);

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::PENDING_MFA);

            return null;
        }

        $user = User::query()->find($pending['user_id'] ?? null);

        return $user instanceof User && $user->is_active && $user->isStaff() ? $user : null;
    }

    private function appAuthentication(): AppAuthentication
    {
        $provider = Filament::getPanel('admin')->getMultiFactorAuthenticationProviders()['app'] ?? null;

        if (! $provider instanceof AppAuthentication) {
            throw new \LogicException('El panel debe tener activa la verificación en dos pasos por app.');
        }

        return $provider;
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('store.home');
    }

    public function showRegister(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        return $user instanceof User ? redirect(self::homeFor($user)) : view('store.auth.register');
    }

    public function register(Request $request, RegisterCustomer $registerCustomer): RedirectResponse
    {
        $key = 'store-register:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Hiciste varios registros seguidos. Intenta en unos minutos.']);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:160'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (CheckoutData::normalizePhone((string) $value) === null) {
                    $fail('Escribe un celular colombiano válido de 10 dígitos.');
                }
            }],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
            'accepts_policy' => ['accepted'],
            'website' => ['max:0'],
        ], [
            'name.required' => 'Escribe tu nombre.',
            'email.required' => 'Escribe tu correo.',
            'email.email' => 'Revisa el correo.',
            'phone.required' => 'Escribe tu celular.',
            'password.required' => 'Crea una contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.letters' => 'La contraseña debe tener letras.',
            'password.numbers' => 'La contraseña debe tener números.',
            'accepts_policy.accepted' => 'Necesitamos tu autorización para crear la cuenta.',
            'website.max' => 'No pudimos crear la cuenta.',
        ]);

        RateLimiter::hit($key, 600);

        try {
            $user = $registerCustomer->handle(
                $data['name'],
                $data['email'],
                (string) CheckoutData::normalizePhone($data['phone']),
                $data['password'],
                $request->boolean('accepts_marketing'),
            );
        } catch (AccessRuleException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('store.account')->with('status', '¡Bienvenido a IComez! Tu cuenta quedó creada.');
    }

    public function showForgot(): View
    {
        return view('store.auth.forgot');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']], ['email.required' => 'Escribe tu correo.', 'email.email' => 'Revisa el correo.']);

        $key = 'store-reset:'.$request->ip();

        if (! RateLimiter::tooManyAttempts($key, 5)) {
            RateLimiter::hit($key, 600);
            Password::sendResetLink(['email' => Str::lower((string) $request->input('email'))]);
        }

        // Mismo mensaje exista o no la cuenta, para no revelar qué correos están registrados.
        return back()->with('status', 'Si el correo tiene una cuenta, te enviamos un enlace para crear una nueva contraseña.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('store.auth.reset', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ], [
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'El enlace no es válido o ya venció. Pide uno nuevo.']);
        }

        return redirect()->route('store.login')->with('status', 'Listo, ya puedes ingresar con tu nueva contraseña.');
    }

    /**
     * Todos los lugares a los que puede entrar, el principal primero (D-63): una persona
     * puede ser, por ejemplo, administradora, vendedora y mensajera a la vez.
     *
     * @return list<array{label: string, url: string, icon: string}>
     */
    public static function destinationsFor(User $user): array
    {
        $destinations = $user->isStaff()
            ? [['label' => 'Panel', 'url' => route('filament.admin.pages.dashboard'), 'icon' => 'heroicon-o-squares-2x2']]
            : [];

        $portals = [
            'customer' => ['label' => 'Mi cuenta', 'route' => 'store.account', 'icon' => 'heroicon-o-user-circle'],
            'seller' => ['label' => 'Portal de vendedor', 'route' => 'store.seller-portal', 'icon' => 'heroicon-o-megaphone'],
            'supplier' => ['label' => 'Portal de proveedor', 'route' => 'store.supplier-portal', 'icon' => 'heroicon-o-building-storefront'],
            'courier' => ['label' => 'Portal de mensajero', 'route' => 'store.courier-portal', 'icon' => 'heroicon-o-truck'],
        ];

        foreach ($user->portals() as $portal) {
            $destinations[] = ['label' => $portals[$portal]['label'], 'url' => route($portals[$portal]['route']), 'icon' => $portals[$portal]['icon']];
        }

        return $destinations;
    }

    /** Página de inicio de cada portal. */
    public static function homeFor(User $user): string
    {
        return match ($user->portal()) {
            'seller' => route('store.seller-portal'),
            'supplier' => route('store.supplier-portal'),
            'customer' => route('store.account'),
            'courier' => route('store.courier-portal'),
            default => route('filament.admin.pages.dashboard'),
        };
    }
}
