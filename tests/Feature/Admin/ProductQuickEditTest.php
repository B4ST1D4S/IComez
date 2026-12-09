<?php

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\CatalogSourceItem;
use App\Models\Category;
use App\Models\Product;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

it('la edición rápida guarda categoría, precio, ganancia y destacado desde la fila', function () {
    actingAsRole('admin', ['is_vat_responsible' => true]);
    $category = Category::factory()->create();
    $variant = sellableVariant(119_000);
    $key = (string) $variant->product_id;

    Livewire::test(ListProducts::class)
        ->call('mountAction', 'quickEdit')->call('callMountedAction')
        ->assertSet('quickEdit', true)
        ->call('updateTableColumnState', 'quick_category', $key, $category->id)
        ->call('updateTableColumnState', 'quick_price', $key, 129_900)
        ->call('updateTableColumnState', 'margin_percent', $key, '35')
        ->call('updateTableColumnState', 'quick_featured', $key, true);

    $product = Product::query()->findOrFail($variant->product_id);

    expect($product->category_id)->toBe($category->id)
        ->and($product->defaultVariant->price)->toBe(129_900)
        ->and($product->margin_percent)->toBe('35.0000')
        ->and($product->is_featured)->toBeTrue()
        ->and($variant->priceChanges()->count())->toBe(1);
});

it('un precio bajo el mínimo en la fila se rechaza con aviso', function () {
    actingAsRole('admin', ['is_vat_responsible' => true]);
    $variant = sellableVariant(119_000, productAttributes: ['margin_percent' => '30']);

    Livewire::test(ListProducts::class, ['quickEdit' => true])
        ->call('updateTableColumnState', 'quick_price', (string) $variant->product_id, 1_000)
        ->assertNotified();

    expect($variant->fresh()->price)->toBe(119_000);
});

it('edita en lote categoría, ganancia y destacado, y aplica el precio sugerido', function () {
    actingAsRole('admin', ['is_vat_responsible' => true]);
    $category = Category::factory()->create();
    $products = collect([sellableVariant(50_000), sellableVariant(60_000)])->map->product;

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('bulkEdit', $products, data: [
            'category_id' => $category->id, 'margin_mode' => 'percent', 'margin_percent' => '25', 'is_featured' => 'yes', 'apply_price' => true,
        ])
        ->assertNotified();

    foreach ($products as $product) {
        $product->refresh();

        expect($product->category_id)->toBe($category->id)
            ->and($product->margin_percent)->toBe('25.0000')
            ->and($product->is_featured)->toBeTrue()
            ->and($product->defaultVariant->price)->not->toBe(50_000);
    }
});

it('muestra la foto del proveedor mientras se descarga la propia', function () {
    actingAsRole('admin');
    $variant = sellableVariant();
    CatalogSourceItem::factory()->create([
        'supplier_offer_id' => $variant->preferred_offer_id,
        'image_urls' => ['https://cdn.example.com/foto.jpg'],
    ]);

    expect($variant->product->fresh()->thumbnailUrl())->toBe('https://cdn.example.com/foto.jpg');

    Livewire::test(ListProducts::class)->assertSeeHtml('cursor:zoom-in');
});

it('las tablas del panel permiten ver hasta 300 registros por página', function () {
    actingAsRole('admin');

    Livewire::test(ListProducts::class)
        ->set('tableRecordsPerPage', 300)
        ->assertSet('tableRecordsPerPage', 300)
        ->assertSeeHtml('300');
});
