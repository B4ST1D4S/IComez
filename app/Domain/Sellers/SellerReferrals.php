<?php

namespace App\Domain\Sellers;

use App\Domain\Codes\CodeGenerator;
use App\Models\Product;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Enlace propio de cada vendedor (ADR-017). Quien entra por el enlace queda atribuido a
 * ese vendedor durante los días configurados (último enlace usado). Si el vendedor tiene
 * la sesión iniciada y hace el pedido por su cliente, el pedido es suyo.
 */
class SellerReferrals
{
    /** Cookie con el código del vendedor que trajo al visitante. */
    public const COOKIE = 'icomez_ref';

    /** Contador del número registrado del vendedor (VEN-00001 → 1). */
    public const CODE_PREFIX = 'VEN';

    /** Caracteres al azar del enlace: sin los que se confunden al leerlos (0/o, 1/l/i). */
    private const RANDOM_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** Palabras del nombre que no cuentan como inicial. */
    private const NAME_CONNECTORS = ['de', 'del', 'la', 'las', 'los', 'y', 'e'];

    public function __construct(private CodeGenerator $codes) {}

    /**
     * Código del vendedor; se crea la primera vez que se necesita. Corto e impredecible:
     * iniciales de sus nombres y apellidos + su número registrado (contador VEN, sin ceros)
     * + 3 caracteres al azar. Ej.: Jhon Paredes Rosso, vendedor 1 → «jpr1k7m».
     * Los enlaces ya compartidos conservan su código anterior.
     */
    public function ensureCode(User $seller): string
    {
        if ($seller->referral_code !== null) {
            return $seller->referral_code;
        }

        $number = (int) Str::afterLast($this->codes->next((int) $seller->organization_id, self::CODE_PREFIX, 5), '-');
        $base = self::initials($seller->name).$number;

        do {
            $code = $base.self::randomSuffix();
        } while (User::query()->where('organization_id', $seller->organization_id)->where('referral_code', $code)->exists());

        $seller->forceFill(['referral_code' => $code])->save();

        return $code;
    }

    /** Iniciales en minúsculas (máximo 4): «Jhon Paredes Rosso» → «jpr». */
    public static function initials(string $name): string
    {
        $initials = Str::of($name)->ascii()->lower()->replaceMatches('/[^a-z\s]/', '')->explode(' ')
            ->filter(fn (string $word) => $word !== '' && ! in_array($word, self::NAME_CONNECTORS, true))
            ->map(fn (string $word) => $word[0])
            ->take(4)
            ->implode('');

        return $initials !== '' ? $initials : 'v';
    }

    private static function randomSuffix(): string
    {
        $suffix = '';

        for ($i = 0; $i < 3; $i++) {
            $suffix .= self::RANDOM_ALPHABET[random_int(0, strlen(self::RANDOM_ALPHABET) - 1)];
        }

        return $suffix;
    }

    /** Vendedor activo de la organización con ese código, o null. */
    public function findSeller(?string $code): ?User
    {
        $code = Str::lower(trim((string) $code));

        if ($code === '' || strlen($code) > 24) {
            return null;
        }

        $seller = User::query()
            ->where('organization_id', app(CurrentOrganization::class)->id())
            ->where('referral_code', $code)
            ->where('is_active', true)
            ->first();

        return $seller?->hasRole('seller') ? $seller : null;
    }

    /** Vendedor al que se atribuye lo que hace este visitante (sesión de vendedor o su enlace). */
    public function sellerFor(Request $request): ?User
    {
        $user = $request->user();

        if ($user instanceof User && $user->portal() === 'seller') {
            return $user->is_active ? $user : null;
        }

        $code = $request->query('ref');

        return $this->findSeller(is_string($code) && $code !== '' ? $code : $request->cookie(self::COOKIE));
    }

    /** Enlace general del vendedor (lleva al inicio de la tienda). */
    public function link(User $seller): string
    {
        return route('store.referral', ['code' => $this->ensureCode($seller)]);
    }

    /** Enlace a un producto con la atribución del vendedor. */
    public function productLink(User $seller, Product $product): string
    {
        return $product->storeUrl().'?ref='.$this->ensureCode($seller);
    }

    /** % de comisión del vendedor: el suyo o el de la organización; null si no hay ninguno. */
    /**
     * Guarda el % de comisión propio (vacío = el general) y el código del enlace desde
     * «Comisión y enlace». Son campos protegidos del usuario: se asignan explícitamente.
     */
    public function updateSettings(User $seller, mixed $commissionRate, string $code): User
    {
        $seller->forceFill([
            'commission_rate' => filled($commissionRate) ? (string) $commissionRate : null,
            'referral_code' => Str::lower(trim($code)),
        ])->save();

        return $seller;
    }

    public function rateFor(User $seller): ?string
    {
        return $seller->commission_rate ?? $seller->organization?->default_commission_rate;
    }
}
