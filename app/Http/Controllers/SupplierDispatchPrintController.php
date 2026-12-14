<?php

namespace App\Http\Controllers;

use App\Domain\Orders\SupplierDispatches;
use App\Models\SupplierDispatch;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Guía imprimible (D-40): rótulo para el paquete y control del mensajero. Nunca muestra
 * costos ni ganancia; solo lo que necesita quien entrega y cobra.
 */
class SupplierDispatchPrintController extends Controller
{
    /** Desde el enlace secreto del proveedor (sin cuenta). */
    public function byToken(string $token, int $dispatch): View
    {
        $resolved = SupplierDispatches::resolveToken($token);
        abort_if($resolved === null, 404);

        return $this->render($this->find($dispatch, fn ($query) => $query->where('supplier_id', $resolved['supplier']->id)));
    }

    /** Desde el panel (personal con orders.view) o el portal del proveedor con usuario. */
    public function byUser(Request $request, int $dispatch): View
    {
        /** @var User $user */
        $user = $request->user();

        $guide = $this->find($dispatch, fn ($query) => $query->where('organization_id', $user->organization_id));

        if ($user->portal() === 'supplier') {
            abort_unless($user->supplier_id !== null && $guide->supplier_id === $user->supplier_id, 404);
        } else {
            abort_unless($user->can('orders.view'), 403);
        }

        return $this->render($guide);
    }

    private function find(int $id, \Closure $scope): SupplierDispatch
    {
        $query = SupplierDispatch::withoutGlobalScopes()->with(['order:id,code,delivery_lat,delivery_lng', 'supplier:id,name'])->whereKey($id);
        $scope($query);

        return $query->firstOrFail();
    }

    private function render(SupplierDispatch $dispatch): View
    {
        return view('supplier.dispatch-print', ['dispatch' => $dispatch]);
    }
}
