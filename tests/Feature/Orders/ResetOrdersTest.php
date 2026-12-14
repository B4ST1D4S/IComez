<?php

use App\Domain\Orders\OrderInventory;
use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\Supplier;
use App\Models\SupplierDispatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

/**
 * Escenario con datos de prueba: una venta completada de stock propio (salida de inventario),
 * otra con reserva, una guía contra entrega del proveedor y una cuenta de cliente en la tienda.
 *
 * @return array{admin: User, variant: ProductVariant, customerUser: User}
 */
function testSalesScenario(): array
{
    $admin = actingAsRole('admin');
    $variant = sellableVariant(ownStock: 10);

    $sold = placeOrder([$variant->id => 2]);
    DB::transaction(fn () => app(OrderInventory::class)->consume($sold, $admin));
    placeOrder([$variant->id => 3]);

    $codVariant = sellableVariant(price: 50_000);
    $codVariant->preferredOffer->supplier->forceFill(['dispatch_payment_methods' => ['cash_on_delivery'], 'dispatch_fee' => 7_000])->save();
    placeOrder([$codVariant->id => 1], ShippingZone::factory()->create(['fee' => 8_000, 'allows_cash_on_delivery' => true]), PaymentMethod::CashOnDelivery);

    $customerUser = User::factory()->create(['organization_id' => $admin->organization_id, 'customer_id' => Customer::query()->first()->id]);
    $customerUser->assignRole('customer');

    return ['admin' => $admin, 'variant' => $variant->fresh(), 'customerUser' => $customerUser];
}

it('sin --confirmar solo muestra lo que borraría', function () {
    testSalesScenario();

    $this->artisan('icomez:reiniciar-pedidos')->expectsOutputToContain('no se borró nada')->assertSuccessful();

    expect(Order::query()->count())->toBe(3)
        ->and(Customer::query()->count())->toBeGreaterThan(0);
});

it('borra pedidos, guías y clientes de prueba, devuelve el stock y reinicia la numeración sin tocar lo demás', function () {
    ['admin' => $admin, 'variant' => $variant, 'customerUser' => $customerUser] = testSalesScenario();

    expect($variant->own_stock)->toBe(8)
        ->and($variant->reserved_stock)->toBe(3)
        ->and(SupplierDispatch::query()->count())->toBe(1);

    $products = Product::query()->count();
    $suppliers = Supplier::query()->count();
    $zones = ShippingZone::query()->count();

    $this->artisan('icomez:reiniciar-pedidos', ['--confirmar' => true, '--force' => true])->assertSuccessful();

    $variant->refresh();
    expect(Order::query()->count())->toBe(0)
        ->and(SupplierDispatch::query()->count())->toBe(0)
        ->and(DB::table('payments')->count())->toBe(0)
        ->and(DB::table('order_items')->count())->toBe(0)
        ->and(Customer::query()->count())->toBe(0)
        ->and(InventoryMovement::query()->count())->toBe(0)
        ->and($variant->own_stock)->toBe(10)
        ->and($variant->reserved_stock)->toBe(0)
        ->and(User::query()->find($customerUser->id))->toBeNull()
        ->and(User::query()->find($admin->id))->not->toBeNull()
        ->and(Product::query()->count())->toBe($products)
        ->and(Supplier::query()->count())->toBe($suppliers)
        ->and(ShippingZone::query()->count())->toBe($zones)
        ->and(DB::table('code_sequences')->whereIn('prefix', ['PED', 'GUIA', 'CLI'])->count())->toBe(0);

    $next = placeOrder([$variant->id => 1]);
    expect($next->code)->toEndWith('-000001');
});

it('con --conservar-clientes deja los clientes y sus cuentas', function () {
    ['customerUser' => $customerUser] = testSalesScenario();

    $this->artisan('icomez:reiniciar-pedidos', ['--confirmar' => true, '--force' => true, '--conservar-clientes' => true])->assertSuccessful();

    expect(Order::query()->count())->toBe(0)
        ->and(Customer::query()->count())->toBeGreaterThan(0)
        ->and(User::query()->find($customerUser->id))->not->toBeNull();
});
