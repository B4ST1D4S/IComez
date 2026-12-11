<?php

use App\Enums\StoreSectionType;
use App\Livewire\Store\Catalog;
use App\Models\Category;
use App\Models\Organization;
use App\Models\StoreSection;
use App\Support\CurrentOrganization;
use App\Support\StoreDeals;
use App\Support\Storefront;
use App\Support\StoreSections;
use Livewire\Livewire;

beforeEach(function () {
    storefrontOrganization();
});

it('en «Todo» mezcla categorías y adelanta los productos de temporada', function () {
    $toys = Category::factory()->create(['name' => 'Juguetes']);
    $home = Category::factory()->create(['name' => 'Hogar']);

    foreach (range(1, 30) as $number) {
        sellableVariant(productAttributes: ['name' => "Juguete {$number}", 'category_id' => $toys->id]);
        sellableVariant(productAttributes: ['name' => "Hogar {$number}", 'category_id' => $home->id]);
    }

    app(CurrentOrganization::class)->get()->update(['season_category_id' => $toys->id]);

    $firstPage = collect(Livewire::test(Catalog::class)->instance()->products()->items());
    $toysFirst = $firstPage->where('category_id', $toys->id)->count();

    // 30 y 30: sin temporada saldrían mitad y mitad; con temporada hay más juguetes, pero mezclados.
    expect($firstPage)->toHaveCount(24)
        ->and($firstPage->where('category_id', $home->id))->not->toBeEmpty()
        ->and($toysFirst)->toBeGreaterThan(12);
});

it('dentro de una categoría o al buscar no se mezcla', function () {
    $toys = Category::factory()->create(['name' => 'Juguetes', 'slug' => 'juguetes']);
    $old = sellableVariant(productAttributes: ['name' => 'Carro viejo', 'category_id' => $toys->id, 'published_at' => now()->subDays(5)]);
    $new = sellableVariant(productAttributes: ['name' => 'Carro nuevo', 'category_id' => $toys->id, 'published_at' => now()]);

    Livewire::test(Catalog::class, ['slug' => 'juguetes'])->assertSeeInOrder(['Carro nuevo', 'Carro viejo']);
});

it('el comando deja la temporada, la pone primera y quita la sección que tapaba la portada', function () {
    Category::factory()->create(['name' => 'Tecnología', 'sort_order' => 1]);
    $toys = Category::factory()->create(['name' => 'Juguetes', 'sort_order' => 5]);

    foreach (StoreSections::suggested() as $attributes) {
        StoreSection::query()->create($attributes);
    }

    // Lo que dejó la versión anterior del comando: la sección de juguetes encima de todo.
    StoreSection::query()->create(['type' => StoreSectionType::Category, 'category_id' => $toys->id, 'sort_order' => 9]);

    $this->artisan('icomez:destacar-categoria', ['nombre' => 'jugueteria'])->assertSuccessful();

    expect(Organization::query()->first()->season_category_id)->toBe($toys->id)
        ->and(Category::query()->whereNull('parent_id')->orderBy('sort_order')->first()->id)->toBe($toys->id)
        ->and(StoreSection::query()->where('type', StoreSectionType::Category->value)->exists())->toBeFalse()
        ->and(StoreSection::query()->orderBy('sort_order')->first()->type)->toBe(StoreSectionType::Hero);

    $this->artisan('icomez:destacar-categoria', ['--quitar' => true])->assertSuccessful();
    expect(Organization::query()->first()->season_category_id)->toBeNull();

    $this->artisan('icomez:destacar-categoria', ['nombre' => 'no-existe'])->assertFailed();
});

it('una sección de la categoría que el administrador puso más abajo no se toca', function () {
    $toys = Category::factory()->create(['name' => 'Juguetes']);
    StoreSection::query()->create(['type' => StoreSectionType::Hero, 'sort_order' => 10]);
    StoreSection::query()->create(['type' => StoreSectionType::Category, 'category_id' => $toys->id, 'sort_order' => 20]);

    $this->artisan('icomez:destacar-categoria', ['nombre' => 'juguetes'])->assertSuccessful();

    expect(StoreSection::query()->where('type', StoreSectionType::Category->value)->exists())->toBeTrue();
});

it('con temporada, la portada y «Lo más pedido» muestran primero sus productos sin cambiar las secciones', function () {
    $toys = Category::factory()->create(['name' => 'Juguetes']);
    $home = Category::factory()->create(['name' => 'Hogar']);
    $featuredHome = sellableVariant(productAttributes: ['name' => 'Licuadora destacada', 'category_id' => $home->id, 'is_featured' => true]);
    $toy = sellableVariant(productAttributes: ['name' => 'Carro a control', 'category_id' => $toys->id, 'published_at' => now()->subMonth()]);
    $hero = StoreSection::query()->create(['type' => StoreSectionType::Hero, 'sort_order' => 10]);
    $trending = StoreSection::query()->create(['type' => StoreSectionType::Trending, 'sort_order' => 20, 'item_limit' => 2]);

    $before = app(StoreSections::class)->products($trending);
    expect($before->first()->id)->toBe($featuredHome->product_id);

    app(CurrentOrganization::class)->get()->update(['season_category_id' => $toys->id]);
    app()->forgetInstance(Storefront::class);
    app()->forgetInstance(StoreSections::class);

    expect(app(StoreSections::class)->products($trending)->pluck('id')->all())->toBe([$toy->product_id, $featuredHome->product_id]);

    $this->get(route('store.home'))->assertOk()->assertSeeInOrder(['Carro a control', 'Licuadora destacada']);
    expect(StoreSection::query()->orderBy('sort_order')->pluck('id')->all())->toBe([$hero->id, $trending->id]);
});

it('el recuadro de la portada Black Friday pone primero la temporada aunque haya ofertas de otras categorías', function () {
    $toys = Category::factory()->create(['name' => 'Juguetes']);
    $deal = sellableVariant(productAttributes: ['name' => 'Secador en oferta']);
    $deal->forceFill(['compare_at_price' => 200_000])->save();
    $toy = sellableVariant(productAttributes: ['name' => 'Muñeca', 'category_id' => $toys->id]);

    $hero = fn () => app(Storefront::class)->seasonFirst(app(Storefront::class)->productQuery())->latest('published_at')->limit(4)->get();

    expect(app(StoreDeals::class)->showcase($hero())->first()->id)->toBe($deal->product_id);

    app(CurrentOrganization::class)->get()->update(['season_category_id' => $toys->id]);
    app()->forgetInstance(Storefront::class);
    app()->forgetInstance(StoreDeals::class);

    $showcase = app(StoreDeals::class)->showcase($hero());

    expect($showcase->first()->id)->toBe($toy->product_id)
        ->and($showcase->pluck('id'))->toContain($deal->product_id);
});
