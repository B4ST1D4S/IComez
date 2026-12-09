<?php

use App\Domain\Storefront\StoreThemes;
use App\Enums\StoreTheme;
use App\Filament\Resources\StoreSections\Pages\ManageStoreSections;
use App\Livewire\Store\DiscoverFeed;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductReaction;
use App\Models\User;
use App\Support\ShopperKey;
use App\Support\SocialSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->organization = storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
    $this->token = str_repeat('a', 40);
});

/** Producto publicado con foto (los productos sin foto no salen en «Descubre»). */
function socialProduct(int $price = 50_000): Product
{
    $product = sellableVariant(price: $price)->product;
    $product->images()->create(['path' => 'products/demo.jpg', 'sort_order' => 1]);

    return $product->fresh();
}

it('sin cuenta se da «me gusta» y se guarda; el estado se lee de una sola vez', function () {
    $product = socialProduct();

    $this->withCredentials()->withCookie(ShopperKey::COOKIE, $this->token)
        ->postJson(route('store.reactions.toggle', $product->id), ['kind' => 'like'])
        ->assertOk()->assertJson(['on' => true, 'like' => true, 'likes' => 1]);

    $this->withCredentials()->withCookie(ShopperKey::COOKIE, $this->token)
        ->postJson(route('store.reactions.toggle', $product->id), ['kind' => 'save'])
        ->assertOk()->assertJson(['save' => true]);

    $this->withCredentials()->withCookie(ShopperKey::COOKIE, $this->token)
        ->getJson(route('store.reactions.states', ['ids' => $product->id.',999999']))
        ->assertOk()
        ->assertJsonPath("states.{$product->id}.like", true)
        ->assertJsonPath("states.{$product->id}.likes", 1)
        ->assertJsonPath('saved', 1);

    // Otro dispositivo ve el total, pero no como suyo.
    $this->withCredentials()->withCookie(ShopperKey::COOKIE, str_repeat('b', 40))
        ->getJson(route('store.reactions.states', ['ids' => $product->id]))
        ->assertJsonPath("states.{$product->id}.like", false)
        ->assertJsonPath("states.{$product->id}.likes", 1);

    // Tocar de nuevo lo quita.
    $this->withCredentials()->withCookie(ShopperKey::COOKIE, $this->token)
        ->postJson(route('store.reactions.toggle', $product->id), ['kind' => 'like'])
        ->assertJson(['on' => false, 'likes' => 0]);

    $this->withCredentials()->withCookie(ShopperKey::COOKIE, $this->token)->get(route('store.saved'))
        ->assertOk()->assertSee('Mis guardados')->assertSee($product->name);
});

it('al iniciar sesión, lo guardado en el dispositivo pasa a la cuenta', function () {
    $product = socialProduct();
    $customer = User::factory()->create(['organization_id' => $this->organization->id, 'email' => 'laura@example.com', 'password' => 'secreto-123']);
    $customer->assignRole('customer');

    $this->withCredentials()->withCookie(ShopperKey::COOKIE, $this->token)
        ->postJson(route('store.reactions.toggle', $product->id), ['kind' => 'save'])->assertOk();

    $this->withCredentials()->withCookie(ShopperKey::COOKIE, $this->token)
        ->post(route('store.login.attempt'), ['email' => 'laura@example.com', 'password' => 'secreto-123'])
        ->assertRedirect();

    $reaction = ProductReaction::query()->withoutGlobalScopes()->sole();
    expect($reaction->owner_key)->toBe('u:'.$customer->id)
        ->and($reaction->user_id)->toBe($customer->id);
});

it('no reacciona a productos no publicados ni a botones apagados', function () {
    $product = socialProduct();
    $hidden = sellableVariant(productAttributes: ['status' => 'paused'])->product;

    $this->postJson(route('store.reactions.toggle', $hidden->id), ['kind' => 'like'])->assertNotFound();
    $this->postJson(route('store.reactions.toggle', $product->id), ['kind' => 'comment'])->assertUnprocessable();

    $this->organization->forceFill(['social_settings' => ['feed' => true, 'buttons' => ['like' => false, 'save' => true, 'share' => true], 'themes' => ['original']]])->save();
    $this->postJson(route('store.reactions.toggle', $product->id), ['kind' => 'like'])->assertForbidden();
});

it('los botones son opcionales: por defecto solo en Vitrina Social y «Descubre»; se activan por estilo', function () {
    $product = socialProduct();
    $admin = User::factory()->create(['organization_id' => $this->organization->id]);
    $admin->assignRole('admin');

    // Por defecto el Original no cambia: ni botones ni accesos nuevos.
    $this->get(route('store.catalog'))->assertOk()->assertDontSee('sa sa-card', false)->assertDontSee(route('store.saved'), false);

    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::SocialShowcase, $admin);
    $this->get(route('store.catalog'))->assertOk()->assertSee('sa sa-rail', false)->assertSee('sc-card', false)->assertSee(route('store.saved'), false);
    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::Original, $admin);

    $this->organization->forceFill(['social_settings' => ['feed' => true, 'buttons' => ['like' => true, 'save' => true, 'share' => true], 'themes' => ['mega']]])->save();
    $this->get(route('store.catalog'))->assertOk()->assertDontSee('sa sa-card', false);

    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::MegaMarket, $admin);
    $this->get(route('store.catalog'))->assertOk()->assertSee('sa sa-card', false);

    $this->get(route('store.discover'))->assertOk()->assertSee($product->name)->assertSee('sa sa-feed', false);
});

it('«Descubre» empieza por el producto compartido, carga más al bajar y se puede apagar', function () {
    $first = socialProduct(10_000);
    foreach (range(1, 7) as $index) {
        socialProduct(20_000 + $index);
    }

    $feed = Livewire::withQueryParams(['producto' => $first->slug])->test(DiscoverFeed::class);
    expect($feed->instance()->products->first()->id)->toBe($first->id)
        ->and($feed->instance()->products)->toHaveCount(7);

    $feed->call('loadMore');
    expect($feed->instance()->products)->toHaveCount(8);

    $this->organization->forceFill(['social_settings' => ['feed' => false]])->save();
    $this->get(route('store.discover'))->assertNotFound();
});

it('el vendedor comparte con su enlace de comisión', function () {
    $product = socialProduct();
    $seller = User::factory()->create(['organization_id' => $this->organization->id, 'referral_code' => 'LAURA7']);
    $seller->assignRole('seller');

    $this->actingAs($seller)->get($product->storeUrl())->assertOk()->assertSee('LAURA7');
});

it('en el panel, marketing configura los botones; un vendedor no', function () {
    $marketing = User::factory()->create(['organization_id' => $this->organization->id]);
    $marketing->assignRole('marketing');
    $this->actingAs($marketing);

    Livewire::test(ManageStoreSections::class)
        ->callAction('socialSettings', ['feed' => false, 'buttons' => ['save'], 'themes' => ['original', 'neo'], 'slide_seconds' => '4'])
        ->assertHasNoActionErrors();

    $saved = $this->organization->fresh()->social_settings;
    expect($saved['feed'])->toBeFalse()
        ->and($saved['buttons'])->toEqual(['like' => false, 'save' => true, 'share' => false])
        ->and($saved['themes'])->toBe(['original', 'neo'])
        ->and($saved['slide_seconds'])->toEqual(4.0);

    $seller = User::factory()->create(['organization_id' => $this->organization->id]);
    $seller->assignRole('seller');
    expect($seller->can('themes.customize'))->toBeFalse();
});

it('Vitrina Social respeta el modo claro y reproduce solas las fotos de los productos con varias fotos', function () {
    $admin = User::factory()->create(['organization_id' => $this->organization->id]);
    $admin->assignRole('admin');
    $multi = socialProduct();
    $multi->images()->create(['path' => 'products/demo-2.jpg', 'sort_order' => 2]);
    $single = socialProduct(30_000);

    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::SocialShowcase, $admin);

    $html = $this->get(route('store.catalog'))->assertOk()
        ->assertSee('data-theme="social"', false)
        ->getContent();

    // La etiqueta <html> no fuerza el oscuro: se ve en claro u oscuro según el cliente.
    preg_match('/<html[^>]*>/', $html, $tag);
    expect($tag[0])->not->toContain('data-force-dark');

    // Solo la tarjeta con varias fotos trae la reproducción automática y sus barras.
    expect(substr_count($html, 'class="sc-bars"'))->toBe(1)
        ->and($html)->toContain('x-intersect:enter.threshold.50="play()"')
        ->and($html)->toContain($single->name);
});

it('Vitrina Social muestra una sola fila de categorías con íconos y marca la activa', function () {
    $admin = User::factory()->create(['organization_id' => $this->organization->id]);
    $admin->assignRole('admin');
    socialProduct();
    $category = Category::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Juguetes', 'slug' => 'juguetes']);

    // Con otro estilo sigue la fila de texto de siempre.
    $this->get(route('store.catalog'))->assertOk()
        ->assertSee('st-catnav', false)
        ->assertDontSee('sc-caps', false);

    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::SocialShowcase, $admin);

    $html = $this->get(route('store.category', $category->slug))->assertOk()->getContent();

    expect($html)->not->toContain('st-catnav')
        ->and(substr_count($html, 'class="sc-caps-wrap"'))->toBe(1)
        ->and($html)->toContain('sc-cap-live')
        ->and($html)->toMatch('/class="sc-cap sc-tone-\d is-on"[^>]*aria-current="page"[^>]*title="Juguetes"/');

    // La portada ya no repite las categorías.
    expect($this->get(route('store.home'))->getContent())->not->toContain('sc-stories');
});

it('el tiempo por foto se toma del panel y un valor inventado vuelve al de por defecto', function () {
    expect(SocialSettings::normalize(['slide_seconds' => '99'])['slide_seconds'])->toBe(SocialSettings::SLIDE_SECONDS_DEFAULT)
        ->and(SocialSettings::normalize(['slide_seconds' => '1.5'])['slide_seconds'])->toBe(1.5);

    $this->organization->forceFill(['social_settings' => SocialSettings::normalize(['feed' => true, 'buttons' => ['like'], 'slide_seconds' => '5'])])->save();
    $product = socialProduct();
    $product->images()->create(['path' => 'products/demo-2.jpg', 'sort_order' => 2]);

    Livewire::test(DiscoverFeed::class)->assertSeeHtml('--sc-slide: 5000ms')->assertSeeHtml('5000)');
});

it('un producto con video corto lo reproduce en Vitrina Social, «Descubre» y la ficha', function () {
    $admin = User::factory()->create(['organization_id' => $this->organization->id]);
    $admin->assignRole('admin');
    $withVideo = socialProduct();
    $withVideo->update(['video_path' => 'products/videos/demo.mp4']);
    $withoutVideo = socialProduct(30_000);

    app(StoreThemes::class)->publishTheme($this->organization, StoreTheme::SocialShowcase, $admin);

    $catalog = $this->get(route('store.catalog'))->assertOk()->getContent();
    expect(substr_count($catalog, 'class="sc-img sc-video"'))->toBe(1)
        ->and($catalog)->toContain('products/videos/demo.mp4')
        ->and($catalog)->toContain('muted loop playsinline preload="none"');

    Livewire::test(DiscoverFeed::class)
        ->assertSeeHtml('products/videos/demo.mp4')
        ->assertSeeHtml('x-on:ended="ended()"');

    $this->get($withVideo->storeUrl())->assertOk()->assertSee('products/videos/demo.mp4', false)->assertSee('Ver video');
    $this->get($withoutVideo->storeUrl())->assertOk()->assertDontSee('Ver video');
});
