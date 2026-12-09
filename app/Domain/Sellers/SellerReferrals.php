<?php

namespace App\Domain\Sellers;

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

    /** Código del vendedor; se crea la primera vez que se necesita. */
    public function ensureCode(User $seller): string
    {
        if ($seller->referral_code !== null) {
            return $seller->referral_code;
        }

        $base = Str::of($seller->name)->before(' ')->ascii()->lower()->replaceMatches('/[^a-z0-9]/', '')->limit(12, '')->toString() ?: 'vende';

        do {
            $code = $base.'-'.Str::lower(Str::random(3));
        } while (User::query()->where('organization_id', $seller->organization_id)->where('referral_code', $code)->exists());

        $seller->forceFill(['referral_code' => $code])->save();

        return $code;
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
    public function rateFor(User $seller): ?string
    {
        return $seller->commission_rate ?? $seller->organization?->default_commission_rate;
    }
}
