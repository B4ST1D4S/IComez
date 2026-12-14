<?php

use App\Domain\Sales\Cart as CartStore;
use App\Enums\AvailabilityStatus;
use App\Enums\ProductStatus;
use App\Livewire\Store\AddToCart;
use App\Livewire\Store\Cart;
use App\Livewire\Store\Catalog;
use App\Models\Category;
use App\Models\Product;
use Livewire\Livewire;

beforeEach(function () {
    storefrontOrganization();
});

it('muestra en el inicio los productos publicados y oculta los no publicados', function () {
    $published = sellableVariant(productAttributes: ['name' => 'Parlante Voltix Boom', 'is_featured' => true]);
    Product::factory()->status(ProductStatus::Approved)->create(['name' => 'Producto en borrador']);

    $this->get(route('store.home'))
        ->assertOk()
        ->assertSee('Parlante Voltix Boom')
        ->assertSee('$119.000')
        ->assertDontSee('Producto en borrador');

    expect($published->product->isAvailableInStore())->toBeTrue();
});

it('muestra la ficha del producto con precio y sin costos del proveedor', function () {
    $variant = sellableVariant(price: 199_900, productAttributes: ['name' => 'Reloj Kinetic Fit']);

    $this->get(route('store.product', $variant->product->slug))
        ->assertOk()
        ->assertSee('Reloj Kinetic Fit')
        ->assertSee('$199.900')
        ->assertSee('application/ld+json', false)
        ->assertDontSee('70000')
        ->assertDontSee('$70.000');
});

it('responde 404 para productos pausados o inexistentes', function () {
    $variant = sellableVariant(productAttributes: ['status' => ProductStatus::Paused]);

    $this->get(route('store.product', $variant->product->slug))->assertNotFound();
    $this->get(route('store.product', 'no-existe'))->assertNotFound();
    $this->get(route('store.category', 'no-existe'))->assertNotFound();
});

it('busca por nombre y filtra por categoría incluyendo subcategorías', function () {
    $parent = Category::factory()->create(['name' => 'Tecnología', 'slug' => 'tecnologia']);
    $child = Category::factory()->create(['name' => 'Audio', 'slug' => 'audio', 'parent_id' => $parent->id]);
    sellableVariant(productAttributes: ['name' => 'Audífonos Pulse', 'category_id' => $child->id]);
    sellableVariant(productAttributes: ['name' => 'Freidora de aire']);

    Livewire::test(Catalog::class)
        ->set('search', 'pulse')
        ->assertSee('Audífonos Pulse')
        ->assertDontSee('Freidora de aire');

    $this->get(route('store.category', 'tecnologia'))
        ->assertOk()
        ->assertSee('Audífonos Pulse')
        ->assertDontSee('Freidora de aire');
});

it('agrega al carrito la variante elegida y avisa al carrito', function () {
    $variant = sellableVariant();

    Livewire::test(AddToCart::class, ['product' => $variant->product])
        ->call('increment')
        ->call('add')
        ->assertDispatched('cart-updated');

    expect(app(CartStore::class)->items())->toBe([$variant->id => 2]);
});

it('no deja agregar una variante agotada', function () {
    $variant = sellableVariant(availability: AvailabilityStatus::OutOfStock);

    Livewire::test(AddToCart::class, ['product' => $variant->product])
        ->call('add')
        ->assertHasErrors('variantId')
        ->assertNotDispatched('cart-updated');

    expect(app(CartStore::class)->items())->toBe([]);
});

it('el carrito muestra subtotal, cambia cantidades y quita productos', function () {
    $variant = sellableVariant(price: 50_000);
    app(CartStore::class)->add($variant->id, 2);

    Livewire::test(Cart::class)
        ->assertSee('$100.000')
        ->call('increment', $variant->id)
        ->assertSee('$150.000')
        ->call('remove', $variant->id)
        ->assertSee('Tu pedido está vacío');
});

it('el carrito limita la cantidad por línea y descarta productos que dejaron de publicarse', function () {
    $variant = sellableVariant();
    $cart = app(CartStore::class);
    $cart->add($variant->id, 500);

    expect($cart->items()[$variant->id])->toBe(CartStore::MAX_QUANTITY_PER_LINE);

    $variant->product->forceFill(['status' => ProductStatus::Paused])->save();

    expect($cart->lines())->toBe([])
        ->and($cart->items())->toBe([]);
});

it('el catálogo continúa solo con los siguientes productos al llegar al final', function () {
    foreach (range(1, 26) as $number) {
        sellableVariant(productAttributes: ['name' => "Producto continuo {$number}"]);
    }

    $catalog = Livewire::test(Catalog::class)
        ->assertSee('Continuar con los siguientes productos')
        ->assertSee('Viendo 24 de 26');

    $catalog->call('loadMore')
        ->assertDontSee('Continuar con los siguientes productos')
        ->assertSet('loadedChunks', 2);

    expect($catalog->instance()->products()->count())->toBe(26);

    $catalog->set('search', 'continuo')->assertSet('loadedChunks', 1);
});
