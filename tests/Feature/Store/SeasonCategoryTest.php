<?php

use App\Enums\StoreSectionType;
use App\Livewire\Store\Catalog;
use App\Models\Category;
use App\Models\Organization;
use App\Models\StoreSection;
use App\Support\CurrentOrganization;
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
