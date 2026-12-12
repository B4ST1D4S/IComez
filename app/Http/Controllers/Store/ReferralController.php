<?php

namespace App\Http\Controllers\Store;

use App\Domain\Sellers\SellerReferrals;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Enlace corto del vendedor: /v/{código} (ADR-017; los /r/ anteriores siguen sirviendo). Lleva al inicio con ?ref=, donde
 * TrackStoreVisit guarda la atribución. Un código que no existe lleva al inicio sin más.
 */
class ReferralController extends Controller
{
    public function __invoke(Request $request, string $code, SellerReferrals $referrals): RedirectResponse
    {
        $seller = $referrals->findSeller($code);

        return redirect()->route('store.home', $seller !== null ? ['ref' => $seller->referral_code] : []);
    }
}
