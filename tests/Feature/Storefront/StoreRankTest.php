<?php

use App\Domain\Catalog\Actions\PrioritizeProducts;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Personal de la tienda con el rol dado. */
function rankStaff(string $role): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->create(['organization_id' => test()->organization->id]);
    $user->assignRole($role);

    return $user->refresh();
}

beforeEach(function () {
    $this->organization = storefrontOrganization();
});

it('pone de primeros los productos de las palabras, en el orden escrito (D-53)', function () {
    $admin = rankStaff('admin');
    $toys = Category::factory()->create(['name' => 'Juguetes']);
    $plain = sellableVariant(productAttributes: ['name' => 'Termo de acero', 'published_at' => now()])->product;
    $console = sellableVariant(productAttributes: ['name' => 'Consola de Video Juegos M8', 'category_id' => $toys->id, 'published_at' => now()->subDays(5)])->product;
    $kart = sellableVariant(productAttributes: ['name' => 'Go Kart Eléctrico Infantil', 'category_id' => $toys->id, 'published_at' => now()->subDays(9)])->product;
    $hidden = Product::factory()->create(['name' => 'Go Kart sin publicar']);

    $found = app(PrioritizeProducts::class)->handle(['Go Kart', 'consola', 'dron'], $admin);

    expect($found)->toBe(['go kart' => 1, 'consola' => 1, 'dron' => 0])
        ->and($kart->refresh()->store_rank)->toBe(1)
        ->and($console->refresh()->store_rank)->toBe(2)
        ->and($plain->refresh()->store_rank)->toBeNull()
        ->and($hidden->refresh()->store_rank)->toBeNull()
        ->and(Organization::query()->find($this->organization->id)->store_priority_keywords)->toBe(['go kart', 'consola', 'dron']);

    // En la tienda salen primero, en ese orden, aunque sean más viejos.
    $this->get(route('store.category', $toys->slug))->assertOk()->assertSeeInOrder([$kart->name, $console->name]);
    $this->get(route('store.catalog'))->assertOk()->assertSeeInOrder([$kart->name, $console->name, $plain->name]);

    // Una lista nueva reemplaza la anterior.
    app(PrioritizeProducts::class)->handle(['consola'], $admin);
    expect($console->refresh()->store_rank)->toBe(1)->and($kart->refresh()->store_rank)->toBeNull();

    // Quitar el orden deja todo como siempre.
    app(PrioritizeProducts::class)->clear($admin);
    expect(Product::query()->whereNotNull('store_rank')->count())->toBe(0);
});

it('el administrador ordena la tienda desde Productos y el vendedor no puede (D-53)', function () {
    $admin = rankStaff('admin');
    $kart = sellableVariant(productAttributes: ['name' => 'Go Kart Pro'])->product;
    $this->actingAs($admin);

    Livewire::test(ListProducts::class)
        ->assertActionVisible('storeOrder')
        ->callAction('storeOrder', data: ['keywords' => ['go kart'], 'replace' => true])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect($kart->refresh()->store_rank)->toBe(1);

    expect(fn () => app(PrioritizeProducts::class)->handle(['go kart'], rankStaff('seller')))
        ->toThrow(HttpException::class);
});

it('la ventana «Primero en la tienda» trae las categorías sin quedarse cargando (D-53)', function () {
    $admin = rankStaff('admin');
    Category::factory()->create(['name' => 'Juguetes']);
    $this->actingAs($admin);

    Livewire::test(ListProducts::class)
        ->mountAction('storeOrder')
        ->assertFormFieldExists('category_id', 'mountedActionSchema0', function (Select $field): bool {
            return ! $field->hasDynamicOptions() && in_array('Juguetes', $field->getOptions(), true);
        });
});
