<?php

namespace App\Domain\Orders;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\SupplierConfirmation;
use App\Models\SupplierDispatch;
use App\Models\User;
use App\Notifications\SupplierDispatchCreated;
use App\Notifications\SupplierDispatchUpdated;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reinicia los datos de ventas de prueba (D-46): pedidos y todo lo que cuelga de ellos
 * (líneas, historial, pagos, guías de transportadora, entregas con su recorrido, guías y
 * confirmaciones de proveedores, comisiones) y, si se pide, los clientes con sus cuentas
 * de tienda. Las numeraciones PED, GUIA y CLI vuelven a empezar en 1.
 *
 * No toca catálogo, productos, proveedores, ofertas, zonas, usuarios del personal,
 * vendedores, proveedores con usuario, temas ni configuración. El stock propio que
 * consumieron las ventas de prueba se devuelve y las reservas quedan en cero.
 */
class ResetOrdersData
{
    /** Tipos de notificación de la campana que solo hablan de pedidos. */
    private const ORDER_NOTIFICATIONS = [SupplierDispatchCreated::class, SupplierDispatchUpdated::class];

    /** Prefijos de numeración que se reinician. */
    private const SEQUENCES = ['PED', 'GUIA'];

    /**
     * Cuenta lo que se borraría, sin borrar nada.
     *
     * @return array<string, int>
     */
    public function preview(bool $withCustomers = true): array
    {
        $orderIds = DB::table('orders')->pluck('id');

        $counts = [
            'pedidos' => $orderIds->count(),
            'líneas de pedido' => DB::table('order_items')->count(),
            'cambios de estado' => DB::table('order_status_changes')->count(),
            'pagos' => DB::table('payments')->count(),
            'guías de transportadora' => DB::table('shipments')->count(),
            'entregas de mensajero' => DB::table('deliveries')->count(),
            'posiciones de recorrido' => DB::table('delivery_positions')->count(),
            'confirmaciones de proveedor' => DB::table('supplier_confirmations')->count(),
            'guías de proveedor' => DB::table('supplier_dispatches')->count(),
            'comisiones de vendedores' => DB::table('seller_commissions')->count(),
            'movimientos de inventario por ventas' => $this->saleMovements()->count(),
            'unidades de stock que vuelven' => (int) -$this->saleMovements()->sum('quantity'),
            'variantes con reservas' => DB::table('product_variants')->where('reserved_stock', '>', 0)->count(),
            'avisos de la campana sobre pedidos' => DB::table('notifications')->whereIn('type', self::ORDER_NOTIFICATIONS)->count(),
        ];

        if ($withCustomers) {
            $counts['clientes'] = DB::table('customers')->count();
            $counts['cuentas de cliente en la tienda'] = $this->customerAccountIds()->count();
        }

        return $counts;
    }

    /**
     * Borra todo en una sola transacción: o queda todo reiniciado o no cambia nada.
     *
     * @return array<string, int>
     */
    public function handle(bool $withCustomers = true): array
    {
        $before = $this->preview($withCustomers);

        DB::transaction(function () use ($withCustomers): void {
            // 1. El stock propio que salió en ventas de prueba vuelve a la bodega.
            foreach ($this->saleMovements()->get(['product_variant_id', 'inventory_lot_id', 'quantity']) as $movement) {
                $units = abs((int) $movement->quantity);
                DB::table('product_variants')->where('id', $movement->product_variant_id)->increment('own_stock', $units);

                if ($movement->inventory_lot_id !== null) {
                    DB::table('inventory_lots')->where('id', $movement->inventory_lot_id)->increment('quantity_available', $units);
                }
            }
            $this->saleMovements()->delete();

            // 2. Sin pedidos no hay reservas.
            DB::table('product_variants')->where('reserved_stock', '>', 0)->update(['reserved_stock' => 0]);

            // 3. Lo que cuelga de los pedidos (hijos primero: algunas llaves no borran en cascada).
            DB::table('delivery_positions')->delete();
            DB::table('deliveries')->delete();
            DB::table('shipments')->delete();
            DB::table('supplier_dispatches')->delete();
            DB::table('supplier_confirmations')->delete();
            DB::table('seller_commissions')->delete();
            DB::table('payments')->delete();
            DB::table('order_status_changes')->delete();
            DB::table('order_items')->delete();
            DB::table('orders')->delete();

            DB::table('notifications')->whereIn('type', self::ORDER_NOTIFICATIONS)->delete();
            DB::table('activity_log')->whereIn('subject_type', $this->auditedTypes($withCustomers))->delete();

            $sequences = self::SEQUENCES;

            // 4. Clientes de prueba y sus cuentas de tienda (solo rol cliente: nunca personal, vendedores ni proveedores).
            if ($withCustomers) {
                $accounts = $this->customerAccountIds();
                DB::table('model_has_roles')->where('model_type', (new User)->getMorphClass())->whereIn('model_id', $accounts)->delete();
                DB::table('model_has_permissions')->where('model_type', (new User)->getMorphClass())->whereIn('model_id', $accounts)->delete();
                DB::table('sessions')->whereIn('user_id', $accounts)->delete();
                DB::table('users')->whereIn('id', $accounts)->delete();
                DB::table('users')->whereNotNull('customer_id')->update(['customer_id' => null]);
                DB::table('customers')->delete();
                $sequences[] = 'CLI';
            }

            // 5. Numeración desde 1 (PED-2026-000001, GUIA-…, CLI-…).
            DB::table('code_sequences')->whereIn('prefix', $sequences)->delete();
        });

        return $before;
    }

    /** Salidas de inventario que generaron las ventas (referencia = pedido). */
    private function saleMovements(): Builder
    {
        return DB::table('inventory_movements')->where('reference_type', (new Order)->getMorphClass());
    }

    /**
     * Usuarios que solo son clientes de la tienda (rol «customer» y nada más).
     *
     * @return Collection<int, int>
     */
    private function customerAccountIds(): Collection
    {
        $userType = (new User)->getMorphClass();
        $roles = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $userType)
            ->select('model_has_roles.model_id', 'roles.name')->get()->groupBy('model_id');

        return DB::table('users')->whereNull('supplier_id')->pluck('id')
            ->filter(fn (int $id) => ($names = $roles->get($id)?->pluck('name')->all()) !== null && $names === ['customer'])
            ->values();
    }

    /** @return list<string> */
    private function auditedTypes(bool $withCustomers): array
    {
        $types = array_map(fn (string $class) => (new $class)->getMorphClass(), [
            Order::class, Payment::class, Shipment::class, Delivery::class, SupplierConfirmation::class, SupplierDispatch::class,
        ]);

        return $withCustomers ? [...$types, (new Customer)->getMorphClass()] : $types;
    }
}
