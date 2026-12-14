<?php

use App\Domain\Analytics\Period;
use App\Domain\Analytics\SalesAnalytics;
use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\PlaceOrder;
use App\Domain\Orders\Actions\RegisterPayment;
use App\Domain\Orders\Actions\ReviewPayment;
use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sellers\SellerCommissions;
use App\Domain\Sellers\SellerReferrals;
use App\Enums\CommissionBasis;
use App\Enums\CommissionStatus;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\SellerCommissions\Pages\ListSellerCommissions;
use App\Filament\Resources\Sellers\Pages\ListSellers;
use App\Filament\Support\Fields;
use App\Filament\Widgets\RadarWidget;
use App\Filament\Widgets\SalesStatsOverview;
use App\Models\Order;
use App\Models\SellerCommission;
use App\Models\ShippingZone;
use App\Models\StoreEntry;
use App\Models\StoreVisit;
use App\Models\User;
use App\Support\CurrentOrganization;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function sellerUser(array $attributes = []): User
{
    $seller = User::factory()->sellerProfileCompleted()->create(array_merge(['organization_id' => app(CurrentOrganization::class)->id(), 'name' => 'Camila Ríos'], $attributes));
    $seller->assignRole('seller');

    return $seller;
}

function orderFor(User $seller, int $price = 119_000, int $quantity = 1, ?int $userId = null): Order
{
    // Con margen definido el pedido guarda el costo unitario (utilidad bruta).
    $variant = sellableVariant($price, productAttributes: ['margin_percent' => '30']);
    $zone = ShippingZone::factory()->create(['fee' => 8_000]);

    return app(PlaceOrder::class)->handle([$variant->id => $quantity], new CheckoutData(
        name: 'Laura Gómez', phone: '573001112233', email: null, shippingZoneId: $zone->id, address: 'Calle 5 # 38-25',
        neighborhood: 'San Fernando', addressDetails: null, notes: null, paymentMethod: PaymentMethod::BankTransfer,
        acceptsDataPolicy: true, userId: $userId, sellerId: $seller->id,
    ));
}

function finishOrder(Order $order, User $staff): Order
{
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $staff);

    withGuide($order);

    foreach ([LogisticsStatus::Preparing, LogisticsStatus::Dispatched, LogisticsStatus::Delivered] as $status) {
        $order = app(ChangeLogisticsStatus::class)->handle($order->fresh(), $status, $staff);
    }

    $payment = app(RegisterPayment::class)->handle($order->fresh(), PaymentMethod::BankTransfer, $order->total, $staff, 'TRX-1');
    app(ReviewPayment::class)->handle($payment, true, $staff);

    // Entregado y pagado: se completa solo (ADR-018).
    return $order->fresh();
}

function storeVisitor(): void
{
    (new RolesAndPermissionsSeeder)->run();
    storefrontOrganization();
}

it('el enlace del vendedor guarda la atribución y cuenta la visita sin datos personales', function () {
    storeVisitor();
    $seller = sellerUser();
    $code = app(SellerReferrals::class)->ensureCode($seller);
    $variant = sellableVariant();

    expect(app(SellerReferrals::class)->link($seller))->toEndWith("/v/{$code}");
    $this->get("/v/{$code}")->assertRedirect(route('store.home', ['ref' => $code]));
    // Los enlaces /r/ compartidos antes del cambio siguen funcionando.
    $this->get("/r/{$code}")->assertRedirect(route('store.home', ['ref' => $code]));

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Mobile')->get(route('store.home', ['ref' => $code]))
        ->assertOk()->assertCookie(SellerReferrals::COOKIE, $code);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Mobile')->withCookie(SellerReferrals::COOKIE, $code)
        ->get($variant->product->storeUrl())->assertOk();

    $productVisit = StoreVisit::query()->where('page_type', 'product')->sole();

    expect(StoreVisit::query()->count())->toBe(2)
        ->and($productVisit->seller_id)->toBe($seller->id)
        ->and($productVisit->product_id)->toBe($variant->product_id)
        ->and($productVisit->is_mobile)->toBeTrue()
        ->and(strlen($productVisit->visitor_hash))->toBe(32);
});

it('no cuenta robots ni al personal', function () {
    storeVisitor();

    $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/')->assertOk();
    $staff = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id()]);
    $staff->assignRole('admin');
    $this->actingAs($staff)->withHeader('User-Agent', 'Mozilla/5.0')->get('/')->assertOk();

    expect(StoreVisit::query()->count())->toBe(0);
});

it('un código de vendedor inválido no atribuye nada', function () {
    storeVisitor();

    $this->get('/v/no-existe')->assertRedirect(route('store.home'));
    $this->withHeader('User-Agent', 'Mozilla/5.0')->get(route('store.home', ['ref' => 'no-existe']))->assertCookieMissing(SellerReferrals::COOKIE);
});

it('el pedido del enlace abre la comisión y se causa sola al completarse', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true, 'default_commission_rate' => '8']);
    $seller = sellerUser();

    $order = orderFor($seller, 119_000, 2);
    $commission = SellerCommission::query()->sole();

    expect($order->seller_id)->toBe($seller->id)
        ->and($commission->status)->toBe(CommissionStatus::Pending)
        ->and($commission->rate)->toBe('8.0000');

    finishOrder($order, $staff);
    $commission->refresh();

    // 8 % sobre los productos (238.000), sin el envío.
    expect($commission->status)->toBe(CommissionStatus::Earned)
        ->and($commission->base_amount)->toBe(238_000)
        ->and($commission->amount)->toBe(19_040)
        ->and($commission->earned_at)->not->toBeNull();
});

it('el % propio del vendedor manda sobre el general y la comisión se anula si se cancela el pedido', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true, 'default_commission_rate' => '8']);
    $seller = sellerUser(['commission_rate' => '12.5']);

    $order = orderFor($seller);
    expect(SellerCommission::query()->sole()->rate)->toBe('12.5000');

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $staff, 'Cliente desistió');

    expect(SellerCommission::query()->sole()->status)->toBe(CommissionStatus::Cancelled);
});

it('nadie se atribuye su propia compra ni a un usuario que no es vendedor', function () {
    actingAsRole('admin', ['is_vat_responsible' => true]);
    $seller = sellerUser();
    $customer = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id()]);
    $customer->assignRole('customer');

    expect(orderFor($seller, userId: $seller->id)->seller_id)->toBeNull()
        ->and(orderFor($customer)->seller_id)->toBeNull()
        ->and(SellerCommission::query()->count())->toBe(0);
});

it('solo paga comisiones por pagar y con permiso', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true, 'default_commission_rate' => '10']);
    $seller = sellerUser();
    $done = finishOrder(orderFor($seller), $staff);
    orderFor($seller);

    $paid = app(SellerCommissions::class)->markPaid(SellerCommission::query()->get(), $staff, 'NEQUI-778');

    expect($paid)->toBe(1)
        ->and(SellerCommission::query()->where('order_id', $done->id)->sole()->payment_reference)->toBe('NEQUI-778')
        ->and(SellerCommission::query()->where('status', CommissionStatus::Pending)->count())->toBe(1);

    $sales = User::factory()->create(['organization_id' => $staff->organization_id]);
    $sales->assignRole('sales');

    expect(fn () => app(SellerCommissions::class)->markPaid(SellerCommission::query()->get(), $sales, null))
        ->toThrow(OrderRuleException::class);
});

it('asigna el vendedor desde el panel a un pedido de WhatsApp', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true, 'default_commission_rate' => '5']);
    $seller = sellerUser();
    $order = placeOrder([sellableVariant()->id => 1]);

    app(SellerCommissions::class)->assignSeller($order, $seller, $staff);

    expect($order->fresh()->seller_id)->toBe($seller->id)
        ->and(SellerCommission::query()->sole()->rate)->toBe('5.0000');

    app(SellerCommissions::class)->assignSeller($order->fresh(), null, $staff);

    expect($order->fresh()->seller_id)->toBeNull()->and(SellerCommission::query()->count())->toBe(0);
});

it('el portal del vendedor muestra su enlace y sus pedidos sin datos de contacto del cliente', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true, 'default_commission_rate' => '10']);
    $seller = sellerUser();
    finishOrder(orderFor($seller), $staff);

    $this->actingAs($seller)->get(route('store.seller-portal'))
        ->assertOk()
        ->assertSee(app(SellerReferrals::class)->link($seller->fresh()))
        ->assertSee('Laura')
        ->assertDontSee('Gómez')
        ->assertDontSee('573001112233')
        ->assertDontSee('Calle 5');

    $this->actingAs($seller)->get(route('store.seller-portal.export'))->assertOk()->assertDownload();
});

it('el vendedor con sesión ve «Compartir con mi enlace» en el producto', function () {
    storeVisitor();
    $seller = sellerUser();
    $variant = sellableVariant();

    $this->actingAs($seller)->get($variant->product->storeUrl())
        ->assertOk()
        ->assertSee('Compartir con mi enlace')
        ->assertSee('?ref='.$seller->fresh()->referral_code, false);
});

it('calcula ventas concretadas, visitas y conversión del periodo', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true]);
    $seller = sellerUser();
    $order = finishOrder(orderFor($seller, 100_000), $staff);
    orderFor($seller, 50_000);

    foreach (['a', 'b', 'c', 'd'] as $visitor) {
        StoreVisit::query()->create(['visited_on' => now('America/Bogota')->toDateString(), 'visitor_hash' => str_repeat($visitor, 32), 'page_type' => 'home', 'path' => '/', 'seller_id' => $seller->id]);
    }

    $summary = app(SalesAnalytics::class)->summary(Period::fromKey('7d'));
    $top = app(SalesAnalytics::class)->topProducts(Period::fromKey('7d'));
    $ranking = app(SalesAnalytics::class)->sellerRanking(Period::fromKey('7d'));

    expect($summary['revenue'])->toBe($order->total)
        ->and($summary['completed'])->toBe(1)
        ->and($summary['placed'])->toBe(2)
        ->and($summary['visitors'])->toBe(4)
        ->and($summary['conversion'])->toBe('50.0')
        ->and($summary['gross_profit'])->toBeGreaterThan(0)
        ->and($top)->toHaveCount(2)
        ->and($ranking[0]['seller_id'])->toBe($seller->id)
        ->and($ranking[0]['visitors'])->toBe(4)
        ->and($ranking[0]['revenue'])->toBe($order->total);
});

it('el inicio del panel muestra el Radar y las cifras a quien ve reportes', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true]);
    $staff->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $staff->save();
    Filament::setCurrentPanel('admin');
    Order::factory()->create(['status' => OrderStatus::Pending, 'placed_at' => now()->subHours(5)]);

    $this->get('/admin')->assertOk();

    Livewire::test(RadarWidget::class, ['pageFilters' => ['period' => '30d']])
        ->assertSee('Esto es lo que ve el Radar')
        ->assertSee('1 pedido espera confirmación');
    Livewire::test(SalesStatsOverview::class, ['pageFilters' => ['period' => '7d']])
        ->assertSee('Ventas concretadas')
        ->assertSee('Utilidad bruta')
        ->assertSee('Visitas a la tienda')
        ->assertSee('open-visits-detail');
    Livewire::test(Dashboard::class)->callAction('export')->assertFileDownloaded();
    Livewire::test(Dashboard::class)->dispatch('open-visits-detail')->assertActionMounted('visitsDetail');
});

it('cada entrada a la tienda cuenta como visita: 3 entradas en el día suman 3', function () {
    storeVisitor();
    $this->travelTo(now('America/Bogota')->setTime(9, 0));
    $browser = fn () => $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0)');

    $browser()->get('/')->assertOk();
    $this->travel(10)->minutes();
    $browser()->get('/')->assertOk();
    $this->travel(2)->hours();
    $browser()->get('/')->assertOk();
    $this->travel(5)->hours();
    $browser()->get('/')->assertOk();

    $entries = StoreEntry::query()->orderBy('id')->get();
    $summary = app(SalesAnalytics::class)->summary(Period::fromKey('7d'));

    expect($entries)->toHaveCount(3)
        ->and($entries->first()->pages)->toBe(2)
        ->and($summary['visits'])->toBe(3)
        ->and($summary['page_views'])->toBe(4);
});

it('el detalle separa las visitas de los vendedores de las demás por origen', function () {
    actingAsRole('admin');
    $seller = sellerUser();

    StoreEntry::factory()->count(3)->fromSeller($seller->id)->create(['is_mobile' => true]);
    StoreEntry::factory()->create(['source' => 'l.instagram.com', 'landing_path' => '/producto/patin-rojo']);
    StoreEntry::factory()->create(['source' => 'whatsapp']);
    StoreEntry::factory()->create();

    $detail = app(SalesAnalytics::class)->visitBreakdown(Period::fromKey('7d'));

    expect($detail['visits'])->toBe(6)
        ->and($detail['from_sellers'])->toBe(3)
        ->and($detail['sellers'][0]['name'])->toBe('Camila Ríos')
        ->and($detail['sellers'][0]['visits'])->toBe(3)
        ->and(collect($detail['sources'])->pluck('visits', 'label')->all())->toMatchArray(['Instagram' => 1, 'WhatsApp' => 1])
        ->and($detail['mobile'])->toBe(3)
        ->and($detail['desktop'])->toBe(3)
        ->and(collect($detail['landings'])->pluck('label'))->toContain('Página de un producto');

    $html = view('filament.pages.visits-detail', ['detail' => $detail])->render();

    expect($html)->toContain('Camila Ríos')->toContain('Instagram')->toContain('Enlaces de vendedores');
});

it('quien no tiene reportes no ve las estadísticas', function () {
    actingAsRole('customer_service');

    expect(RadarWidget::canView())->toBeFalse()
        ->and(SalesStatsOverview::canView())->toBeFalse();
});

it('el panel de comisiones paga en lote', function () {
    $staff = actingAsRole('finance', ['is_vat_responsible' => true, 'default_commission_rate' => '10']);
    $admin = User::factory()->create(['organization_id' => $staff->organization_id]);
    $admin->assignRole('admin');
    $seller = sellerUser();
    finishOrder(orderFor($seller), $admin);
    Filament::setCurrentPanel('admin');
    $commissions = SellerCommission::query()->get();

    Livewire::test(ListSellerCommissions::class)
        ->assertCanSeeTableRecords($commissions)
        ->callTableBulkAction('markPaid', $commissions, data: ['reference' => 'TRX-55'])
        ->assertNotified();

    expect(SellerCommission::query()->sole()->status)->toBe(CommissionStatus::Paid);
});

it('«Comisión y enlace» guarda el % propio y el código del vendedor', function () {
    actingAsRole('admin', ['default_commission_rate' => '8']);
    $seller = sellerUser(['referral_code' => 'jennifer-djg']);

    Livewire::test(ListSellers::class)
        ->callTableAction('edit', $seller, data: ['commission_rate' => '12', 'referral_code' => 'jpr1k7m'])
        ->assertHasNoTableActionErrors();

    $seller->refresh();
    expect((float) $seller->commission_rate)->toBe(12.0)
        ->and($seller->referral_code)->toBe('jpr1k7m');

    // Vacío vuelve al % general.
    Livewire::test(ListSellers::class)
        ->callTableAction('edit', $seller, data: ['commission_rate' => null, 'referral_code' => 'jpr1k7m'])
        ->assertHasNoTableActionErrors();

    expect($seller->fresh()->commission_rate)->toBeNull();
});

it('sobre la ganancia liquida venta menos IVA, costo, gastos y mensajería que asume la tienda', function () {
    $staff = actingAsRole('admin', [
        'is_vat_responsible' => true, 'default_commission_rate' => '40', 'commission_basis' => 'profit',
        'packaging_cost' => 2_000, 'payment_fee_percent' => '2',
    ]);
    $order = orderFor(sellerUser(), 119_000);
    $item = $order->items()->sole();

    expect(SellerCommission::query()->sole()->basis)->toBe(CommissionBasis::Profit)
        ->and($item->unit_cost)->not->toBeNull()
        ->and($item->unit_expenses)->toBeGreaterThanOrEqual(2_000)
        ->and((float) $item->expense_percent)->toBe(2.0);

    finishOrder($order, $staff);
    $commission = SellerCommission::query()->sole();
    // 119.000 − IVA 19.000 − costo − gastos fijos − 2 % de 119.000 (2.380); el envío lo pagó el cliente.
    $profit = 119_000 - 19_000 - $item->unit_cost - $item->unit_expenses - 2_380;

    expect($commission->status)->toBe(CommissionStatus::Earned)
        ->and($commission->base_amount)->toBe($profit)
        ->and($commission->amount)->toBe(intdiv($profit * 40, 100))
        ->and($commission->breakdown['shipping_absorbed'])->toBe(0)
        ->and($commission->breakdown['tax'])->toBe(19_000)
        ->and($commission->breakdown['profit'])->toBe($profit);

    // La mensajería costó más de lo que pagó el cliente: la diferencia sale de la ganancia y se reliquida.
    app(SellerCommissions::class)->registerShippingCost($order->fresh(), 15_000, $staff);
    $commission->refresh();

    expect($commission->base_amount)->toBe($profit - 7_000)
        ->and($commission->breakdown['shipping_cost_source'])->toBe('registered')
        ->and($commission->amount)->toBe(intdiv(($profit - 7_000) * 40, 100));

    // Sin ganancia no hay comisión.
    app(SellerCommissions::class)->registerShippingCost($order->fresh(), 500_000, $staff);

    expect($commission->fresh()->amount)->toBe(0)
        ->and($commission->fresh()->breakdown['profit'])->toBeLessThan(0);
});

it('con envío gratis descuenta la tarifa de la zona y la comisión ya pagada no se toca', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => false, 'default_commission_rate' => '20', 'commission_basis' => 'profit']);
    $order = orderFor(sellerUser(), 119_000);
    $order->forceFill(['shipping_fee' => 0, 'total' => $order->subtotal])->save();
    $item = $order->items()->sole();

    finishOrder($order->fresh(), $staff);
    $commission = SellerCommission::query()->sole();
    $profit = 119_000 - $item->unit_cost - $item->unit_expenses - 8_000;

    expect($commission->breakdown['shipping_cost_source'])->toBe('zone')
        ->and($commission->breakdown['tax'])->toBe(0)
        ->and($commission->base_amount)->toBe($profit);

    app(SellerCommissions::class)->markPaid([$commission], $staff, 'TRX-9');
    app(SellerCommissions::class)->registerShippingCost($order->fresh(), 50_000, $staff);

    expect($commission->fresh()->base_amount)->toBe($profit)
        ->and($order->fresh()->shipping_cost)->toBe(50_000);
});

it('cambiar la base no altera los pedidos que ya estaban en curso', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true, 'default_commission_rate' => '10']);
    $order = orderFor(sellerUser(), 119_000);
    $staff->organization->forceFill(['commission_basis' => 'profit'])->save();

    finishOrder($order, $staff);

    expect(SellerCommission::query()->sole())
        ->basis->toBe(CommissionBasis::Sale)
        ->base_amount->toBe(119_000)
        ->amount->toBe(11_900);
});

it('la base sobre la ganancia y su liquidación solo las ve quien puede ver costos; el vendedor ve su %', function () {
    $staff = actingAsRole('finance', ['is_vat_responsible' => true, 'default_commission_rate' => '30', 'commission_basis' => 'profit']);
    // Paga comisiones pero no ve costos.
    Role::findOrCreate('commissions_only', 'web')->syncPermissions(['commissions.manage']);
    $staff->syncRoles(['commissions_only']);
    $admin = User::factory()->create(['organization_id' => $staff->organization_id]);
    $admin->assignRole('admin');
    $seller = sellerUser();
    finishOrder(orderFor($seller), $admin);
    $commission = SellerCommission::query()->sole();
    Filament::setCurrentPanel('admin');

    Livewire::test(ListSellerCommissions::class)
        ->assertCanSeeTableRecords([$commission])
        ->assertSee('Reservada')
        ->assertTableActionHidden('breakdown', $commission);

    $this->actingAs($admin);
    Livewire::test(ListSellerCommissions::class)
        ->assertTableActionVisible('breakdown', $commission)
        ->mountTableAction('breakdown', $commission)
        ->assertHasNoErrors();

    $this->view('filament.commission-breakdown', [
        'breakdown' => $commission->breakdown, 'rate' => $commission->rate, 'pending' => false,
        'estimate' => ['base' => $commission->base_amount, 'amount' => $commission->amount],
    ])->assertSee('Costo del proveedor')->assertSee(Fields::cop($commission->amount));

    $this->actingAs($seller)->get(route('store.seller-portal'))
        ->assertOk()
        ->assertSee('sobre la ganancia de cada venta')
        ->assertDontSee('Costo del proveedor');
});

it('recalcula con el % nuevo las comisiones sin pagar y nunca toca las pagadas', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true]);
    $seller = sellerUser();
    $paid = SellerCommission::query()->where('order_id', finishOrder(orderFor($seller), $staff)->id)->sole();
    app(SellerCommissions::class)->markPaid([$paid], $staff, 'TRX-1');
    $earned = SellerCommission::query()->where('order_id', finishOrder(orderFor($seller), $staff)->id)->sole();
    $pending = SellerCommission::query()->where('order_id', orderFor($seller)->id)->sole();

    expect($earned->amount)->toBe(0)->and($earned->rate)->toBeNull();

    $seller->forceFill(['commission_rate' => '15'])->save();
    $all = SellerCommission::query()->with(['order', 'seller'])->get();

    expect(app(SellerCommissions::class)->previewRecalculation($all, false))
        ->toMatchArray(['count' => 2, 'changed' => 2, 'before' => 17_850, 'after' => 35_700]); // la en curso ya estimaba con el % nuevo

    $result = app(SellerCommissions::class)->recalculate($all, $staff, false);

    expect($result)->toBe(['changed' => 2, 'before' => 17_850, 'after' => 35_700])
        ->and($earned->fresh())->amount->toBe(17_850)->rate->toBe('15.0000')
        ->and($earned->fresh()->note)->toContain('sin % → 15 %')->toContain($staff->name)
        ->and($pending->fresh()->rate)->toBe('15.0000')
        ->and($paid->fresh())->amount->toBe(0)->status->toBe(CommissionStatus::Paid);

    // Sin cambios no deja notas repetidas.
    expect(app(SellerCommissions::class)->recalculate($all, $staff, false)['changed'])->toBe(0);
});

it('recalcular puede pasar a la base actual y exige permiso', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true, 'default_commission_rate' => '10']);
    $seller = sellerUser();
    $commission = SellerCommission::query()->where('order_id', finishOrder(orderFor($seller), $staff)->id)->sole();
    $staff->organization->forceFill(['commission_basis' => 'profit'])->save();

    app(SellerCommissions::class)->recalculate([$commission->fresh()], $staff, true);

    expect($commission->fresh())->basis->toBe(CommissionBasis::Profit)
        ->base_amount->toBeLessThan(100_000)
        ->and($commission->fresh()->note)->toContain('sobre la ganancia');

    expect(fn () => app(SellerCommissions::class)->recalculate([$commission], $seller, false))->toThrow(OrderRuleException::class);
});

it('desde Vendedores y Comisiones se recalcula con vista previa', function () {
    $staff = actingAsRole('admin', ['is_vat_responsible' => true]);
    $seller = sellerUser();
    finishOrder(orderFor($seller), $staff);
    $seller->forceFill(['commission_rate' => '20'])->save();
    Filament::setCurrentPanel('admin');

    Livewire::test(ListSellers::class)
        ->callTableAction('recalculateCommissions', $seller, data: ['use_current_basis' => false])
        ->assertNotified('1 comisiones recalculadas');

    expect(SellerCommission::query()->sole()->amount)->toBe(23_800);

    $seller->forceFill(['commission_rate' => '10'])->save();
    $commissions = SellerCommission::query()->get();

    Livewire::test(ListSellerCommissions::class)
        ->callTableBulkAction('recalculate', $commissions, data: ['use_current_basis' => false])
        ->assertNotified('1 comisiones recalculadas');

    expect(SellerCommission::query()->sole()->amount)->toBe(11_900);
});
