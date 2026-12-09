<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Quién da «me gusta» o guarda (ADR-020): la cuenta del cliente o, sin sesión, un
 * identificador aleatorio del dispositivo (cookie). No identifica a la persona.
 */
final class ShopperKey
{
    public const COOKIE = 'icomez_dispositivo';

    private const MINUTES = 60 * 24 * 730;

    private const REQUEST_KEY = 'icomez.device_token';

    public static function current(): string
    {
        $user = auth()->user();

        return $user instanceof User ? self::forUser($user) : 'd:'.self::deviceToken();
    }

    public static function forUser(User $user): string
    {
        return 'u:'.$user->id;
    }

    /** Token del dispositivo; si no existe se crea y se guarda en una cookie por 2 años. */
    public static function deviceToken(): string
    {
        $request = request();
        $cached = $request->attributes->get(self::REQUEST_KEY);

        if (is_string($cached)) {
            return $cached;
        }

        $token = $request->cookie(self::COOKIE);

        if (! is_string($token) || preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            $token = Str::random(40);
            Cookie::queue(Cookie::make(self::COOKIE, $token, self::MINUTES, httpOnly: true, sameSite: 'lax'));
        }

        $request->attributes->set(self::REQUEST_KEY, $token);

        return $token;
    }

    /** Token del dispositivo si ya existe (sin crear uno nuevo). */
    public static function existingDeviceToken(): ?string
    {
        $token = request()->cookie(self::COOKIE);

        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 ? $token : null;
    }
}
