<?php

use App\Domain\Orders\Actions\PlaceOrder;
use App\Domain\Orders\CheckoutData;
use App\Enums\AvailabilityStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\ShippingZone;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Support\CurrentOrganization;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Configuración de Pest
|--------------------------------------------------------------------------
| Las pruebas de Feature usan PostgreSQL (base icomez_test) porque el esquema usa
| funciones propias de PostgreSQL (jsonb, índices parciales, CHECK).
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/**
 * Crea una organización activa y un usuario con el rol indicado, y lo autentica.
 *
 * @param  array<string, mixed>  $organizationAttributes
 */
function actingAsRole(string $role, array $organizationAttributes = []): User
{
    (new RolesAndPermissionsSeeder)->run();

    $organization = Organization::factory()->create($organizationAttributes);
    app(CurrentOrganization::class)->set($organization);

    $user = User::factory()->create(['organization_id' => $organization->id]);
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

/**
 * Organización de la tienda pública (slug de config) responsable de IVA, ya activa.
 *
 * @param  array<string, mixed>  $attributes
 */
function storefrontOrganization(array $attributes = []): Organization
{
    $organization = Organization::factory()->create(array_merge([
        'slug' => config('icomez.storefront_organization'),
        'is_vat_responsible' => true,
        'whatsapp_number' => '573001234567',
    ], $attributes));
    app(CurrentOrganization::class)->set($organization);

    return $organization;
}

/**
 * Variante publicada y vendible: producto publicado (IVA 19 %), precio y oferta activa.
 *
 * @param  array<string, mixed>  $productAttributes
 */
function sellableVariant(int $price = 119_000, int $ownStock = 0, array $productAttributes = [], AvailabilityStatus $availability = AvailabilityStatus::ReportedAvailable): ProductVariant
{
    $product = Product::factory()->status(ProductStatus::Published)->create(array_merge(['tax_rate' => '19', 'published_at' => now()], $productAttributes));
    $variant = ProductVariant::factory()->priced($price)->create(['product_id' => $product->id]);
    $variant->forceFill(['own_stock' => $ownStock])->save();
    $offer = SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'cost' => 70_000, 'availability_status' => $availability]);
    $variant->forceFill(['preferred_offer_id' => $offer->id])->save();

    return $variant->fresh();
}

/**
 * Registra la guía de envío del pedido (obligatoria para despachar sin mensajero, ADR-018).
 */
function withGuide(Order $order): Order
{
    Shipment::factory()->create(['order_id' => $order->id, 'organization_id' => $order->organization_id]);

    return $order;
}

/**
 * Crea un pedido real con PlaceOrder.
 *
 * @param  array<int, int>  $items  variante => cantidad
 */
function placeOrder(array $items, ?ShippingZone $zone = null, PaymentMethod $method = PaymentMethod::BankTransfer, string $phone = '573001112233'): Order
{
    $zone ??= ShippingZone::factory()->create(['fee' => 8_000]);

    return app(PlaceOrder::class)->handle($items, new CheckoutData(
        name: 'Laura Gómez',
        phone: $phone,
        email: 'laura@example.com',
        shippingZoneId: $zone->id,
        address: 'Calle 5 # 38-25',
        neighborhood: 'San Fernando',
        addressDetails: null,
        notes: null,
        paymentMethod: $method,
        acceptsDataPolicy: true,
    ));
}
