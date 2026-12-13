<?php

use App\Enums\StorePalette;
use App\Filament\Pages\CommercialSettings;
use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\OffersRelationManager;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Filament\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Livewire\Panel\PalettePicker;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Support\SystemStatus;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Activa la autenticación en dos pasos del usuario para pasar el middleware obligatorio. */
function withMfa(User $user): User
{
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();

    return $user;
}

it('exige autenticación en dos pasos antes de usar el panel', function () {
    actingAsRole('admin');

    $this->get('/admin/productos')->assertRedirectContains('multi-factor-authentication');
});

it('un usuario sin rol no entra al panel', function () {
    $user = actingAsRole('admin');
    $user->syncRoles([]);

    $this->get('/admin')->assertForbidden();
});

it('muestra las páginas principales del panel', function (string $url) {
    withMfa(actingAsRole('admin'));

    $this->get($url)->assertOk();
})->with([
    '/admin',
    '/admin/productos',
    '/admin/productos/create',
    '/admin/proveedores',
    '/admin/proveedores/create',
    '/admin/categorias',
    '/admin/configuracion-comercial',
]);

it('la barra lateral se contrae y se despliega al pasar el cursor', function () {
    withMfa(actingAsRole('admin'));

    $this->get('/admin')
        ->assertOk()
        ->assertSee('icz-sidebar-hovering', false)
        ->assertSee('data-navigate-once', false);
});

it('crea un producto con la carga rápida desde el panel', function () {
    actingAsRole('admin');
    $category = Category::factory()->withMargin(25)->create();
    $supplier = Supplier::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => 'Parlante portátil Z',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'cost' => '50.000',
            'cost_tax_rate' => '0.00',
            'cost_basis' => 'unit',
            'inbound_cost' => '0',
            'availability_status' => 'reported_available',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::query()->where('name', 'Parlante portátil Z')->sole();
    expect($product->defaultVariant->offers()->sole()->cost)->toBe(50000);
});

it('muestra variantes con precio mínimo y permite fijar el precio', function () {
    actingAsRole('admin');
    $product = Product::factory()->create(['category_id' => Category::factory()->withMargin(25)->create()->id]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'cost' => 105000]);

    Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
        ->assertOk()
        ->assertSee('$140.000')
        ->callTableAction('setPrice', $variant, ['price' => '150.000'])
        ->assertHasNoTableActionErrors();

    expect($variant->fresh()->price)->toBe(150000);
});

it('oculta costos y ofertas a roles sin permiso', function () {
    $user = actingAsRole('sales');
    $product = Product::factory()->create();
    ProductVariant::factory()->create(['product_id' => $product->id]);

    expect(OffersRelationManager::canViewForRecord($product, EditProduct::class))->toBeFalse();

    Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
        ->assertTableColumnHidden('cost')
        ->assertTableColumnHidden('minimum');

    expect($user->can('viewAny', SupplierOffer::class))->toBeFalse();
});

it('ventas no puede abrir la configuración comercial ni crear proveedores', function () {
    withMfa(actingAsRole('sales'));

    $this->get('/admin/configuracion-comercial')->assertForbidden();
    $this->get('/admin/proveedores/create')->assertForbidden();
});

it('guarda la configuración comercial', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => null]);

    Livewire::test(CommercialSettings::class)
        ->fillForm([
            'is_vat_responsible' => true,
            'price_rounding' => 'to_100',
            'packaging_cost' => '1.500',
            'other_cost_percent' => '0',
            'payment_fee_percent' => '2.99',
            'payment_fee_fixed' => '900',
            'whatsapp_number' => '573001234567',
            'bre_b_key' => '@icomez',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $organization = $user->organization->fresh();
    expect($organization->is_vat_responsible)->toBeTrue()
        ->and($organization->packaging_cost)->toBe(1500)
        ->and($organization->payment_fee_fixed)->toBe(900)
        ->and($organization->bre_b_key)->toBe('@icomez');
});

it('lista proveedores y crea uno con contactos', function () {
    actingAsRole('purchasing');

    Livewire::test(ListSuppliers::class)->assertOk();

    Livewire::test(CreateSupplier::class)
        ->fillForm([
            'name' => 'Distribuidora Prueba',
            'status' => 'active',
            'contacts' => [['name' => 'Ana', 'whatsapp' => '3001234567', 'is_primary' => true]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Supplier::query()->where('name', 'Distribuidora Prueba')->sole()->contacts()->count())->toBe(1);
});

it('renderiza el listado de productos y categorías', function () {
    actingAsRole('admin');
    Product::factory()->count(3)->create();

    Livewire::test(ListProducts::class)->assertOk()->assertCountTableRecords(3);
    Livewire::test(ManageCategories::class)->assertOk();
});

it('las tablas del panel recuerdan registros por página y búsqueda al recargar', function () {
    actingAsRole('admin');
    Product::factory()->create(['name' => 'Lonchera plegable']);
    Product::factory()->create(['name' => 'Micrófono']);

    Livewire::test(ListProducts::class)
        ->set('tableRecordsPerPage', 1000)
        ->searchTable('Lonchera');

    Livewire::test(ListProducts::class)
        ->assertSet('tableRecordsPerPage', 1000)
        ->assertSet('tableSearch', 'Lonchera')
        ->assertCountTableRecords(1);
});

it('el menú de usuario del panel ofrece la paleta de colores y la guarda en la cuenta', function () {
    $admin = withMfa(actingAsRole('admin'));

    $this->get('/admin')->assertOk()
        ->assertSee('Paleta de colores')
        ->assertSee(StorePalette::Classic->getLabel());

    Livewire::test(PalettePicker::class)->call('choose', StorePalette::Sage->value);
    expect($admin->fresh()->store_palette)->toBe(StorePalette::Sage->value);

    // El panel se pinta con la paleta elegida (verde salvia, no el terracota de la tienda).
    preg_match('/--primary-600:oklch\(([\d.]+) ([\d.]+) ([\d.]+)\)/', $this->get('/admin')->getContent(), $primary);
    expect((float) $primary[3])->toBeGreaterThan(120)->toBeLessThan(180);

    // Una paleta inventada no se guarda.
    Livewire::test(PalettePicker::class)->call('choose', 'neon');
    expect($admin->fresh()->store_palette)->toBe(StorePalette::Sage->value);
});

it('el administrador ve el estado del sistema (solo lectura); otros roles no', function () {
    config(['queue.default' => 'database', 'cache.default' => 'database']);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->getTimestamp(), 'created_at' => now()->subMinutes(30)->getTimestamp()]);

    withMfa(actingAsRole('admin'));

    $this->get('/admin/estado-del-sistema')->assertOk()
        ->assertSee('Estado del sistema')
        ->assertSee('Base de datos (PostgreSQL)')
        ->assertSee('No, es opcional')
        ->assertSee('revisa que la cola esté corriendo');

    $marketing = withMfa(actingAsRole('marketing'));
    $this->actingAs($marketing)->get('/admin/estado-del-sistema')->assertForbidden();
});

it('el panel avisa en todas las páginas si la cola de trabajos está detenida', function () {
    config(['queue.default' => 'database']);
    withMfa(actingAsRole('admin'));

    $this->get('/admin')->assertOk()->assertDontSee('La cola de trabajos no está corriendo');

    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->getTimestamp(), 'created_at' => now()->subMinutes(20)->getTimestamp()]);

    $this->get('/admin')->assertOk()->assertSee('La cola de trabajos no está corriendo')->assertSee('1 tarea esperando');
});

it('con muchas tareas acumuladas pero la cola viva, no la da por detenida: muestra que está procesando', function () {
    config(['queue.default' => 'database']);
    withMfa(actingAsRole('admin'));
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->getTimestamp(), 'created_at' => now()->subMinutes(40)->getTimestamp()]);

    Cache::put(SystemStatus::HEARTBEAT_KEY, now()->subMinute()->getTimestamp());

    $this->get('/admin')->assertOk()
        ->assertDontSee('La cola de trabajos no está corriendo')
        ->assertSee('Procesando en segundo plano: 1 tarea pendiente');

    Cache::put(SystemStatus::HEARTBEAT_KEY, now()->subMinutes(20)->getTimestamp());

    $this->get('/admin')->assertOk()->assertSee('La cola de trabajos no está corriendo');
});

it('una tarea en curso también cuenta como cola viva', function () {
    config(['queue.default' => 'database']);
    $old = now()->subMinutes(40)->getTimestamp();
    DB::table('jobs')->insert([
        ['queue' => 'sync', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => now()->subMinutes(2)->getTimestamp(), 'available_at' => $old, 'created_at' => $old],
        ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $old, 'created_at' => $old],
    ]);

    expect(app(SystemStatus::class)->queueLooksStalled())->toBeFalse();
});

it('el aviso de la cola da la instrucción del entorno: script en local, registros de Railway en la nube', function () {
    expect(SystemStatus::queueFixHint())->toContain('iniciar-icomez.ps1');

    app()->detectEnvironment(fn () => 'production');

    expect(SystemStatus::queueFixHint())->toContain('Railway')->not->toContain('iniciar-icomez.ps1');
});
