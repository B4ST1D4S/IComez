<?php

use App\Domain\Sales\Cart as CartStore;
use App\Domain\Storefront\StorefrontRuleException;
use App\Domain\Storefront\StoreThemes;
use App\Enums\AvailabilityStatus;
use App\Enums\ChristmasPalette;
use App\Enums\StoreTheme;
use App\Filament\Resources\StoreSections\Pages\ManageStoreSections;
use App\Livewire\Store\Cart;
use App\Models\Organization;
use App\Models\Product;
use App\Models\StoreSection;
use App\Models\StoreThemeVersion;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Storefront;
use App\Support\StoreSections;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/** Personal de la organización de la tienda con el rol dado. */
function themeStaff(string $role): User
{
    $user = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->getOrFail()->id]);
    $user->assignRole($role);

    return $user->refresh();
}

beforeEach(function () {
    $this->organization = storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
});

it('el tema Original no agrega nada: la tienda se ve como siempre', function () {
    $this->get('/')->assertOk()
        ->assertDontSee('data-theme=', false)
        ->assertDontSee('st-mega-bar', false)
        ->assertDontSee('st-neo-ticker', false);
});

it('elegir un borrador no cambia la tienda; publicarlo sí, y queda en el historial', function () {
    $admin = themeStaff('admin');
    $themes = app(StoreThemes::class);

    $themes->saveDraft($this->organization, StoreTheme::MegaMarket, $admin);
    $this->get('/')->assertDontSee('data-theme=', false);

    $themes->publishDraft($this->organization, $admin);

    expect($this->organization->fresh()->store_theme)->toBe(StoreTheme::MegaMarket);
    $this->get('/')->assertOk()->assertSee('data-theme="mega"', false)->assertSee('Todas las categorías');

    $published = StoreThemeVersion::query()->sole();
    expect($published->status)->toBe(StoreThemeVersion::PUBLISHED)
        ->and($published->published_by)->toBe($admin->id)
        ->and($published->published_at)->not->toBeNull();
});

it('se puede volver a una versión anterior y al diseño original', function () {
    $admin = themeStaff('admin');
    $themes = app(StoreThemes::class);

    $future = $themes->publishTheme($this->organization, StoreTheme::FutureMarket, $admin);
    $themes->publishTheme($this->organization, StoreTheme::NeoCommerce, $admin);

    expect($future->fresh()->status)->toBe(StoreThemeVersion::SUPERSEDED);

    $themes->restore($this->organization, $future->fresh(), $admin);
    expect($this->organization->fresh()->store_theme)->toBe(StoreTheme::FutureMarket)
        ->and(StoreThemeVersion::query()->where('restored_from_id', $future->id)->exists())->toBeTrue()
        ->and(StoreThemeVersion::query()->where('status', StoreThemeVersion::PUBLISHED)->count())->toBe(1);

    $themes->restoreOriginal($this->organization, $admin);
    expect($this->organization->fresh()->store_theme)->toBe(StoreTheme::Original);
    $this->get('/')->assertDontSee('data-theme=', false);
});

it('marketing prepara borradores pero no publica; un vendedor ni siquiera elige', function () {
    $themes = app(StoreThemes::class);
    $marketing = themeStaff('marketing');

    $themes->saveDraft($this->organization, StoreTheme::PremiumStore, $marketing);

    expect(fn () => $themes->publishDraft($this->organization, $marketing))->toThrow(StorefrontRuleException::class, 'permiso')
        ->and(fn () => $themes->restoreOriginal($this->organization, $marketing))->toThrow(StorefrontRuleException::class, 'permiso')
        ->and($this->organization->fresh()->store_theme)->toBe(StoreTheme::Original);

    $seller = themeStaff('seller');
    expect(fn () => $themes->saveDraft($this->organization, StoreTheme::NeoCommerce, $seller))->toThrow(StorefrontRuleException::class, 'permiso');
});

it('la vista previa solo la ve quien la abre; los clientes siguen viendo el tema publicado', function () {
    $marketing = themeStaff('marketing');

    $this->actingAs($marketing)
        ->get(route('store.theme-preview', ['theme' => 'neo', 'pagina' => 'catalogo']))
        ->assertRedirect(route('store.catalog'));

    $this->actingAs($marketing)->get('/')->assertSee('data-theme="neo"', false)->assertSee('Vista previa:');

    auth()->logout();
    $this->flushSession();
    $this->get('/')->assertDontSee('data-theme=', false)->assertDontSee('Vista previa:');

    $customer = User::factory()->create(['organization_id' => $this->organization->id]);
    $customer->assignRole('customer');
    $this->actingAs($customer)->get(route('store.theme-preview', ['theme' => 'neo']))->assertForbidden();

    expect($this->organization->fresh()->store_theme)->toBe(StoreTheme::Original);
});

it('inicio, catálogo, producto y pedido vivo funcionan con los cinco temas', function () {
    $admin = themeStaff('admin');
    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }
    $variant = sellableVariant();
    $product = $variant->product;
    $product->images()->create(['path' => 'products/demo.jpg', 'sort_order' => 1]);

    foreach (StoreTheme::cases() as $theme) {
        app(StoreThemes::class)->publishTheme($this->organization, $theme, $admin);

        // Botones sociales: siempre en Vitrina Social; en los demás estilos, solo si se activan.
        $buttons = $theme === StoreTheme::SocialShowcase ? 'assertSee' : 'assertDontSee';
        $this->get('/')->assertOk()->{$buttons}('class="sa sa-', false);
        $this->get(route('store.catalog'))->assertOk()->assertSee($product->name)->{$buttons}('class="sa sa-', false);
        $this->get($product->storeUrl())->assertOk()->assertSee($product->name)->{$buttons}('sa sa-page', false);
        $this->get(route('store.discover'))->assertOk()->assertSee($product->name)->assertSee('Lo quiero');
        $this->get(route('store.saved'))->assertOk()->assertSee('Mis guardados');
        $this->postJson(route('store.reactions.toggle', $product->id), ['kind' => 'like'])->assertOk();

        app(CartStore::class)->add($variant->id);
        Livewire::test(Cart::class)->assertSee($product->name);
        app(CartStore::class)->clear();
    }

    expect($product->fresh()->price ?? null)->toBe($product->price ?? null);
});

it('en el panel se ven los temas y el administrador publica con confirmación', function () {
    $admin = themeStaff('admin');
    $this->actingAs($admin);

    Livewire::test(ManageStoreSections::class)
        ->assertSee('Estilo de la tienda')
        ->assertSee('Future Market')
        ->assertSee('Mega Market')
        ->callAction('saveThemeDraft', arguments: ['theme' => 'premium'])
        ->assertSee('Borrador')
        ->callAction('publishDraft')
        ->assertHasNoActionErrors();

    expect(Organization::query()->find($this->organization->id)->store_theme)->toBe(StoreTheme::PremiumStore);
});

it('Black Friday solo muestra descuentos y cuenta regresiva reales', function () {
    $admin = themeStaff('admin');
    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }
    $plain = sellableVariant(price: 50_000);
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::BlackFriday, $admin);

    $this->get('/')->assertOk()
        ->assertSee('data-theme="blackfriday"', false)
        ->assertSee('data-force-dark', false)
        ->assertDontSee('Termina en')
        ->assertDontSee('Ahorras');

    $deal = sellableVariant(price: 75_000);
    $deal->forceFill(['compare_at_price' => 100_000])->save();
    StoreSection::query()->where('type', 'on_sale')->update(['ends_at' => now()->addDays(2)]);

    $this->get('/')->assertOk()
        ->assertSee('<small>Hasta</small> <b>-25%</b>', false)
        ->assertSee('bf-card group is-deal', false)
        ->assertSee('Termina en')
        ->assertSee('Ahorras $25.000');

    expect($plain->fresh()->price)->toBe(50_000);
});

it('Black Friday reproduce con transición las fotos de los productos con varias fotos', function () {
    $admin = themeStaff('admin');
    $multi = sellableVariant(price: 40_000)->product;
    $multi->images()->create(['path' => 'products/a.jpg', 'sort_order' => 1]);
    $multi->images()->create(['path' => 'products/b.jpg', 'sort_order' => 2]);
    $single = sellableVariant(price: 30_000)->product;
    $single->images()->create(['path' => 'products/c.jpg', 'sort_order' => 1]);
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::BlackFriday, $admin);

    $html = $this->get(route('store.catalog'))->assertOk()->getContent();

    expect(substr_count($html, 'bf-media bf-media-multi'))->toBe(1)
        ->and($html)->toContain('x-intersect:enter.threshold.50="play()"')
        ->and($html)->toContain('bf-count');
});

it('Navidad Premium pinta la nieve, la cinta, la portada navideña y la cuenta regresiva real (D-48)', function () {
    $admin = themeStaff('admin');
    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }
    sellableVariant(price: 60_000);
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::Christmas, $admin);

    $this->travelTo(Carbon::parse('2026-12-14 10:00', 'America/Bogota'));
    $this->get('/')->assertOk()
        ->assertSee('data-theme="navidad"', false)
        ->assertSee('data-force-dark', false)
        ->assertSee('data-xmas="borgona"', false)
        ->assertSee('id="xm-snow"', false)
        ->assertSee('xm-ribbon', false)
        ->assertSee('Feliz Navidad')
        ->assertSee('Faltan para Navidad')
        ->assertSee('Regalo estrella');

    $this->travelTo(Carbon::parse('2026-12-28 10:00', 'America/Bogota'));
    $this->get('/')->assertOk()->assertDontSee('Faltan para Navidad')->assertSee('próspero Año Nuevo');

    $this->travelTo(Carbon::parse('2026-03-10 10:00', 'America/Bogota'));
    $this->get('/')->assertOk()->assertDontSee('Faltan para Navidad')->assertDontSee('próspero Año Nuevo');
});

it('el administrador cambia los colores de Navidad desde el panel (D-48)', function () {
    $admin = themeStaff('admin');
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::Christmas, $admin);
    $this->actingAs($admin);

    Livewire::test(ManageStoreSections::class)
        ->assertActionVisible('christmasColors')
        ->callAction('christmasColors', data: ['christmas_palette' => 'pino'])
        ->assertHasNoActionErrors();

    expect(Organization::query()->find($this->organization->id)->christmas_palette)->toBe(ChristmasPalette::Pine);

    auth()->logout();
    $this->get('/')->assertOk()->assertSee('data-xmas="pino"', false);
});

it('la nieve y los colores de Navidad no salen con otros estilos (D-48)', function () {
    $this->get('/')->assertOk()->assertDontSee('xm-snow', false)->assertDontSee('data-xmas', false);
});

it('Vitrina Confianza muestra de entrada buscador, ofertas reales, tendencia y sellos de compra segura (D-51)', function () {
    $admin = themeStaff('admin');
    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }
    $deal = sellableVariant(price: 80_000);
    $deal->update(['compare_at_price' => 100_000]);
    $regular = sellableVariant(price: 30_000);
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::Trust, $admin);

    $this->get('/')->assertOk()
        ->assertSee('data-theme="confianza"', false)
        ->assertSee('Directo del importador')
        ->assertSee('¿Qué estás buscando hoy?')
        ->assertSee('Ofertas')
        ->assertSee('Tendencia')
        ->assertSee('Hasta <b>-20%</b>', false)
        ->assertSee($deal->product->name)
        ->assertSee($regular->product->name)
        ->assertSee('Pagas cuando confirmamos')
        ->assertSee('Personas reales que te atienden por WhatsApp.')
        ->assertDontSee('· NIT');

    $this->organization->forceFill(['legal_name' => 'IComez S.A.S.', 'tax_id' => '901234567-1'])->save();
    $this->get('/')->assertOk()->assertSee('IComez S.A.S. · NIT 901234567-1');
});

it('Vitrina Confianza marca como agotado lo que no se puede vender (D-57)', function () {
    $admin = themeStaff('admin');
    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }
    $soldOut = sellableVariant(price: 625_000, availability: AvailabilityStatus::OutOfStock);
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::Trust, $admin);

    $this->get('/')->assertOk()
        ->assertSee($soldOut->product->name)
        ->assertSee('cf-tile is-soldout', false)
        ->assertSee('data-sold-out', false);

    $soldOut->preferredOffer->update(['availability_status' => AvailabilityStatus::ReportedAvailable]);
    $this->get('/')->assertOk()->assertDontSee('data-sold-out', false);
});

it('en la portada lo agotado va al final y solo completa si faltan disponibles (D-64)', function () {
    $admin = themeStaff('admin');
    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }
    foreach (range(1, 8) as $day) {
        sellableVariant(price: 100_000 + $day)->product->forceFill(['published_at' => now()->subDays($day + 1)])->save();
    }
    $soldOut = sellableVariant(price: 625_000, availability: AvailabilityStatus::OutOfStock);
    $soldOut->product->forceFill(['published_at' => now()])->save();
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::Trust, $admin);

    $this->get('/')->assertOk()->assertSee('class="cf-tile"', false)->assertDontSee('cf-tile is-soldout', false);

    $products = Product::query()->whereKey([$soldOut->product_id, ...Product::query()->whereKeyNot($soldOut->product_id)->limit(2)->pluck('id')])->get()
        ->sortByDesc(fn (Product $product) => $product->id === $soldOut->product_id)->values();
    $ordered = app(Storefront::class)->availableFirst($products);

    expect($ordered->last()->id)->toBe($soldOut->product_id)
        ->and(app(Storefront::class)->availableFirst($products, 2)->modelKeys())->not->toContain($soldOut->product_id);
});

it('todos los estilos muestran «Agotado» y no dejan pedir lo agotado (D-65)', function (StoreTheme $theme) {
    $admin = themeStaff('admin');
    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }
    sellableVariant(price: 99_000, productAttributes: ['name' => 'Parlante Disponible']);
    sellableVariant(price: 625_000, productAttributes: ['name' => 'Triwiler Agotado'], availability: AvailabilityStatus::OutOfStock);
    app(StoreThemes::class)->publishTheme($this->organization, $theme, $admin);

    $this->get('/')->assertOk();
    $this->get(route('store.catalog'))->assertOk()
        ->assertSee('Triwiler Agotado')
        ->assertSee('data-sold-out', false)
        ->assertSee('Lo quiero: pedir Parlante Disponible', false)
        ->assertDontSee('Lo quiero: pedir Triwiler Agotado', false);
})->with(fn () => StoreTheme::cases());

it('la franja superior se oculta y se vuelve a mostrar con un clic desde Estilo de la tienda (D-51)', function () {
    $admin = themeStaff('admin');

    $this->get('/')->assertOk()->assertSee('st-promo-bar', false);

    $this->actingAs($admin);
    Livewire::test(ManageStoreSections::class)->callAction('promoBar')->assertHasNoActionErrors();
    expect(Organization::query()->find($this->organization->id)->show_promo_bar)->toBeFalse();

    auth()->logout();
    $this->get('/')->assertOk()->assertDontSee('st-promo-bar', false);

    $this->actingAs($admin);
    Livewire::test(ManageStoreSections::class)->callAction('promoBar');
    expect(Organization::query()->find($this->organization->id)->show_promo_bar)->toBeTrue();
});
