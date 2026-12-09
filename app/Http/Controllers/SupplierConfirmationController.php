<?php

namespace App\Http\Controllers;

use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierConfirmations;
use App\Models\SupplierConfirmation;
use App\Support\CurrentOrganization;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Página del proveedor para confirmar existencias de un pedido (ADR-018). Se entra con el
 * enlace secreto que recibe por WhatsApp; no necesita cuenta. Muestra solo referencias y
 * cantidades (nada del cliente ni precios de venta).
 */
class SupplierConfirmationController extends Controller
{
    public function show(string $token): View
    {
        $confirmation = $this->find($token);

        return view('supplier.confirmation', [
            'confirmation' => $confirmation,
            'order' => $confirmation->order,
        ]);
    }

    public function respond(Request $request, string $token, SupplierConfirmations $confirmations): RedirectResponse
    {
        $confirmation = $this->find($token);
        $answers = $request->input('items', []);
        $availability = [];

        foreach ($confirmation->items as $item) {
            $value = is_array($answers) ? ($answers[$item['order_item_id']] ?? null) : null;

            if (! in_array($value, ['yes', 'no'], true)) {
                return back()->withErrors(['items' => 'Marca «Sí hay» o «No hay» en cada producto.'])->withInput();
            }

            $availability[$item['order_item_id']] = $value === 'yes';
        }

        $request->validate(['note' => ['nullable', 'string', 'max:250']]);

        try {
            $confirmations->respond($confirmation, $availability, 'link', note: $request->string('note')->toString() ?: null, ip: $request->ip());
        } catch (OrderRuleException $exception) {
            return back()->withErrors(['items' => $exception->getMessage()]);
        }

        return redirect()->route('supplier.confirmation', $token)->with('status', '¡Gracias! Ya le avisamos al equipo de IComez.');
    }

    private function find(string $token): SupplierConfirmation
    {
        abort_if(strlen($token) !== 64, 404);

        /** @var SupplierConfirmation $confirmation */
        $confirmation = SupplierConfirmation::withoutGlobalScopes()->with(['order' => fn ($query) => $query->withoutGlobalScopes(), 'supplier' => fn ($query) => $query->withoutGlobalScopes(), 'organization'])
            ->where('token', $token)->firstOrFail();

        app(CurrentOrganization::class)->set($confirmation->organization);

        return $confirmation;
    }
}
