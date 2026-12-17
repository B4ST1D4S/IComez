<?php

use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePalette;
use App\Enums\StoreSectionType;
use App\Filament\Resources\StoreSections\Pages\ManageStoreSections;
use App\Filament\Resources\StoreSections\StoreSectionResource;
use App\Models\StoreSection;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\StoreAppearance;
use App\Support\StoreSections;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Support\Colors\Color;
use Livewire\Livewire;

/** Cliente registrado de la organización de la tienda. */
function storeCustomer(): User
{
    $user = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->getOrFail()->id]);
    $user->assignRole('customer');

    return $user->refresh();
}

it('la tienda se pinta con la paleta Nova por defecto', function () {
    storefrontOrganization();

    $this->get('/')->assertOk()->assertSee('data-palette="nova"', false);
});

it('el administrador cambia la paleta y habilita las que puede elegir el cliente', function () {
    $admin = actingAsRole('admin', ['slug' => config('icomez.storefront_organization')]);

    // La paleta vive en «Diseño de la tienda», junto al estilo y las secciones del inicio.
    Livewire::test(ManageStoreSections::class)
        ->assertSee('Paleta: Nova cálida')
        ->callAction('paletteSettings', ['store_palette' => 'mixed', 'allowed_palettes' => ['classic', 'sage']])
        ->assertHasNoFormErrors();

    // La dirección antigua ya no sale en el menú y lleva al módulo unificado.
    $admin->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $admin->save();
    $this->get('/admin/apariencia-tienda')->assertRedirect(StoreSectionResource::getUrl());

    $appearance = app(StoreAppearance::class);
    expect($appearance->organizationPalette())->toBe(StorePalette::Mixed)
        ->and(array_map(fn (StorePalette $palette) => $palette->value, $appearance->choosablePalettes()))->toBe(['classic', 'mixed', 'sage']);
});

it('el cliente registrado elige su paleta y modo; solo entre las permitidas', function () {
    $organization = storefrontOrganization(['allowed_palettes' => ['classic']]);
    (new RolesAndPermissionsSeeder)->run();
    $customer = storeCustomer();

    $this->actingAs($customer)->postJson(route('store.appearance'), ['palette' => 'classic', 'mode' => 'dark'])
        ->assertOk()->assertJson(['palette' => 'classic', 'mode' => 'dark']);

    $this->get('/')->assertSee('data-palette="classic"', false)->assertSee('data-account-mode="dark"', false);

    $this->postJson(route('store.appearance'), ['palette' => 'sage'])->assertStatus(422);

    // Si el administrador quita las opciones, vuelve a la paleta de la tienda.
    $organization->update(['allowed_palettes' => null]);
    $this->get('/')->assertSee('data-palette="nova"', false);
});

it('quien no ha iniciado sesión no guarda apariencia', function () {
    storefrontOrganization();

    $this->postJson(route('store.appearance'), ['mode' => 'dark'])->assertUnauthorized();
});

it('sin secciones configuradas el inicio usa la versión sugerida y no repite productos', function () {
    storefrontOrganization();
    $product = sellableVariant()->product;

    // Con un solo producto aparece en «Lo más pedido»; «Recién llegados» quedaría repetido y se oculta.
    $this->get('/')->assertOk()
        ->assertSee('Directo del importador')
        ->assertSee('Lo más pedido')
        ->assertDontSee('Recién llegados')
        ->assertSee($product->name);
});

it('las secciones respetan orden, vigencia y visibilidad', function () {
    storefrontOrganization();
    sellableVariant();
    StoreSection::factory()->banner('Black Friday IComez')->create(['sort_order' => 1]);
    StoreSection::factory()->banner('Promo vencida')->create(['ends_at' => now()->subDay()]);
    StoreSection::factory()->banner('Promo futura')->create(['starts_at' => now()->addDay()]);
    StoreSection::factory()->banner('Oculta')->create(['is_active' => false]);
    StoreSection::factory()->create(['type' => StoreSectionType::NewArrivals, 'title' => 'Lo nuevo', 'sort_order' => 2]);

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['Black Friday IComez', 'Lo nuevo'])
        ->assertDontSee('Promo vencida')
        ->assertDontSee('Promo futura')
        ->assertDontSee('Oculta');
});

it('promociones muestra solo productos con precio antes y tendencia ordena por lo más pedido', function () {
    $admin = actingAsRole('admin', ['slug' => config('icomez.storefront_organization')]);
    $regular = sellableVariant(price: 30_000);
    $onSale = sellableVariant(price: 30_000);
    $onSale->forceFill(['compare_at_price' => 45_000])->save();
    $popular = sellableVariant(price: 20_000);
    app(ChangeOrderStatus::class)->handle(placeOrder([$popular->id => 5]), OrderStatus::Confirmed, $admin);
    placeOrder([$regular->id => 1]);

    $sections = app(StoreSections::class);
    $promo = $sections->products(new StoreSection(['type' => StoreSectionType::OnSale, 'item_limit' => 8]));
    $trending = $sections->products(new StoreSection(['type' => StoreSectionType::Trending, 'item_limit' => 3]));

    expect($promo->modelKeys())->toBe([$onSale->product_id])
        ->and($trending->modelKeys()[0])->toBe($popular->product_id)
        ->and($trending->modelKeys()[1])->toBe($regular->product_id);
});

it('una sección de productos sin resultados no se muestra', function () {
    storefrontOrganization();
    sellableVariant();
    StoreSection::factory()->create(['type' => StoreSectionType::OnSale, 'title' => 'Ofertas relámpago']);

    $this->get('/')->assertOk()->assertDontSee('Ofertas relámpago');
});

it('marketing arma el inicio desde el panel; otros roles no', function () {
    actingAsRole('marketing');

    Livewire::test(ManageStoreSections::class)->callAction('suggested');
    expect(StoreSection::query()->count())->toBe(count(StoreSections::suggested()));

    $user = actingAsRole('inventory');
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();
    $this->get('/admin/inicio-tienda')->assertForbidden();
    $this->get('/admin/apariencia-tienda')->assertForbidden();
});

it('el administrador ve todas las paletas en la luna para probarlas; solo él ve el cambio', function () {
    $admin = actingAsRole('admin', ['slug' => config('icomez.storefront_organization')]);

    $this->get('/')->assertSee('Salvia')->assertSee('Vista previa del administrador');
    $this->postJson(route('store.appearance'), ['palette' => 'sage'])->assertOk();
    $this->get('/')->assertSee('data-palette="sage"', false);

    auth()->logout();
    $this->get('/')->assertSee('data-palette="nova"', false)->assertDontSee('Vista previa del administrador');
});

it('el panel usa la misma paleta que el usuario ve en la tienda', function () {
    $admin = actingAsRole('admin', ['slug' => config('icomez.storefront_organization')]);
    $admin->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $admin->forceFill(['store_palette' => 'champagne'])->save();

    $this->get('/admin/pedidos')->assertOk()
        ->assertSee('icz-brand-accent', false)
        ->assertSee('--primary-600:'.Color::convertToOklch('#7e6129'), false);
});
