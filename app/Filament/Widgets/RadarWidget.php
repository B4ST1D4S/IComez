<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\Period;
use App\Domain\Analytics\SalesAnalytics;
use App\Enums\AvailabilityStatus;
use App\Enums\CatalogChangeType;
use App\Enums\CommissionStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentRecordStatus;
use App\Enums\ProductStatus;
use App\Enums\SupplierConfirmationStatus;
use App\Filament\Resources\CatalogSourceItems\CatalogSourceItemResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Resources\SellerCommissions\SellerCommissionResource;
use App\Filament\Widgets\Concerns\ReadsDashboardPeriod;
use App\Models\CatalogChange;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SellerCommission;
use App\Models\SupplierConfirmation;
use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Radar»: revisa solo pedidos, catálogo, visitas y vendedores y muestra lo que necesita
 * atención hoy, cada cosa con su botón para resolverla (ADR-017). Sin configurar nada.
 */
class RadarWidget extends Widget
{
    use ReadsDashboardPeriod;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.radar';

    /**
     * @return list<array{tone: string, icon: string, title: string, body: string, url: ?string, cta: ?string}>
     */
    public function insights(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        $analytics = app(SalesAnalytics::class);
        $period = $this->period();
        $items = [];

        if ($user->can('orders.view')) {
            $waiting = Order::query()->where('status', OrderStatus::Pending->value)->where('placed_at', '<', now()->subHours(2))->count();

            if ($waiting > 0) {
                $items[] = self::item('danger', 'heroicon-o-clock', ($waiting === 1 ? '1 pedido espera' : "{$waiting} pedidos esperan").' confirmación hace más de 2 horas', 'Confirma disponibilidad y escríbeles por WhatsApp antes de que se enfríen.', OrderResource::getUrl(), 'Ver pedidos');
            }
        }

        if ($user->can('orders.view')) {
            $unavailable = SupplierConfirmation::query()->whereIn('status', [SupplierConfirmationStatus::Unavailable->value, SupplierConfirmationStatus::Partial->value])
                ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::Pending->value))->count();

            if ($unavailable > 0) {
                $items[] = self::item('danger', 'heroicon-o-x-circle', $unavailable === 1 ? '1 proveedor respondió que no tiene todo' : "{$unavailable} proveedores respondieron que no tienen todo", 'Escríbele al cliente para ofrecerle otra opción o cancelar el pedido.', OrderResource::getUrl(), 'Ver pedidos');
            }

            $waitingSupplier = SupplierConfirmation::query()->where('status', SupplierConfirmationStatus::Pending->value)
                ->where('requested_at', '<', now()->subHour())
                ->whereHas('order', fn (Builder $order) => $order->where('status', OrderStatus::Pending->value))->count();

            if ($waitingSupplier > 0) {
                $items[] = self::item('warning', 'heroicon-o-chat-bubble-left-right', $waitingSupplier === 1 ? '1 proveedor no ha confirmado existencia' : "{$waitingSupplier} proveedores no han confirmado existencia", 'Abre el pedido y toca «Preguntar a…» para enviarle el enlace por WhatsApp.', OrderResource::getUrl(), 'Ver pedidos');
            }

            $proofs = Payment::query()->whereIn('source', ['customer', 'courier'])->where('status', PaymentRecordStatus::PendingReview->value)->count();

            if ($proofs > 0 && $user->can('payments.approve')) {
                $items[] = self::item('warning', 'heroicon-o-banknotes', $proofs === 1 ? '1 pago por verificar' : "{$proofs} pagos por verificar", 'Comprobantes que subieron los clientes o efectivo por recibir de los mensajeros. Al aprobarlos (cuando recibas el efectivo), los pedidos entregados se completan solos.', OrderResource::getUrl(), 'Revisar');
            }
        }

        if ($user->can('catalog_sync.manage') && $user->can('offers.view_costs')) {
            $belowMinimum = CatalogChange::query()->unreviewed()->where('type', CatalogChangeType::CostUp->value)
                ->with(['product.defaultVariant.offers', 'product.organization', 'product.category.parent'])->latest('created_at')->limit(300)->get()
                ->pluck('product')->filter()->unique('id')
                ->filter(fn (Product $product) => $product->defaultVariant?->price !== null && (ProductsTable::breakdown($product)?->isBelowMinimum($product->defaultVariant->price) ?? false))
                ->count();

            if ($belowMinimum > 0) {
                $items[] = self::item('danger', 'heroicon-o-arrow-trending-up', ($belowMinimum === 1 ? '1 producto quedó vendiéndose' : "{$belowMinimum} productos quedaron vendiéndose").' por debajo del mínimo', 'El proveedor subió el costo. Aplica el precio sugerido en lote desde las novedades.', CatalogSourceItemResource::getUrl('index', ['tab' => 'cost_up']), 'Revisar costos');
            }
        }

        if ($user->can('products.view')) {
            // Agotado en todos sus proveedores: si uno se agota pero otro tiene, se sigue vendiendo con ese (D-35).
            $outOfStock = Product::query()->where('status', ProductStatus::Published->value)
                ->whereHas('defaultVariant', fn (Builder $variant) => $variant->where('own_stock', '<=', 0)
                    ->whereHas('offers', fn (Builder $offer) => $offer->where('is_active', true)->where('availability_status', AvailabilityStatus::OutOfStock->value))
                    ->whereDoesntHave('offers', fn (Builder $offer) => $offer->where('is_active', true)->where('availability_status', '!=', AvailabilityStatus::OutOfStock->value)))
                ->count();

            if ($outOfStock > 0) {
                $items[] = self::item('warning', 'heroicon-o-no-symbol', $outOfStock === 1 ? '1 producto publicado está agotado en el proveedor' : "{$outOfStock} productos publicados están agotados en el proveedor", 'Siguen en la tienda. Pausa esos productos o busca otro proveedor para no vender lo que no hay.', ProductResource::getUrl('index', ['tab' => 'published']), 'Ver productos');
            }

            $repeated = Product::query()->whereNull('merged_into_id')
                ->whereNotIn('status', [ProductStatus::Archived->value, ProductStatus::Rejected->value])
                ->whereRaw('lower(products.reference) in ('.Product::DUPLICATE_REFERENCES_SQL.')')
                ->count();

            if ($repeated > 0 && $user->can('products.update')) {
                $items[] = self::item('warning', 'heroicon-o-square-2-stack', "{$repeated} productos tienen la referencia repetida", 'Es el mismo producto de distintos proveedores y el cliente lo ve dos veces. Selecciónalos y toca «Unir productos repetidos».', ProductResource::getUrl('index', ['tab' => 'duplicates']), 'Unir');
            }

            $withoutCategory = Product::query()->whereNull('category_id')->where('status', '!=', ProductStatus::Archived->value)->count();

            if ($withoutCategory > 0) {
                $items[] = self::item('warning', 'heroicon-o-tag', $withoutCategory === 1 ? '1 producto sin categoría' : "{$withoutCategory} productos sin categoría", 'No aparecen en el menú de la tienda. Selecciónalos y usa «Cambiar categoría».', ProductResource::getUrl('index', ['tab' => 'without_category']), 'Asignar categoría');
            }

            $imported = Product::query()->where('status', ProductStatus::Imported->value)->count();

            if ($imported > 0) {
                $items[] = self::item('info', 'heroicon-o-sparkles', $imported === 1 ? '1 producto nuevo del proveedor espera precio' : "{$imported} productos nuevos del proveedor esperan precio", 'Llegaron con la sincronización. Ponles precio y publícalos.', ProductResource::getUrl('index', ['tab' => 'imported']), 'Revisar');
            }
        }

        foreach ($analytics->viewedWithoutSales($period, 15, 1) as $product) {
            $items[] = self::item('info', 'heroicon-o-eye', "«{$product['name']}» tuvo {$product['visitors']} visitas y ninguna venta", 'Interesa pero no convence: revisa precio, fotos o descripción, o ponlo en promoción.', $user->can('products.update') ? ProductResource::getUrl('edit', ['record' => $product['product_id']]) : null, 'Mejorar');
        }

        if ($user->can('commissions.manage')) {
            $due = (int) SellerCommission::query()->where('status', CommissionStatus::Earned->value)->sum('amount');

            if ($due > 0) {
                $items[] = self::item('warning', 'heroicon-o-banknotes', 'Hay '.self::cop($due).' en comisiones por pagar', 'Pedidos completados de tus vendedores. Págalas y márcalas en lote.', SellerCommissionResource::getUrl(), 'Pagar');
            }
        }

        $best = collect($analytics->sellerRanking($period))->first(fn (array $seller) => $seller['revenue'] > 0);

        if ($best !== null) {
            $items[] = self::item('success', 'heroicon-o-trophy', "{$best['name']} es el mejor vendedor del periodo", self::cop($best['revenue']).' en ventas concretadas con '.$best['completed'].' pedidos.', null, null);
        }

        $peak = $analytics->peakMoments($period);

        if ($peak['weekday'] !== null && $peak['hour'] !== null) {
            $items[] = self::item('success', 'heroicon-o-bolt', "Tus clientes compran más los {$peak['weekday']} cerca de las ".self::hour($peak['hour']), 'Publica promociones y estados de WhatsApp un poco antes de esa hora.', null, null);
        }

        return $items;
    }

    public function periodLabel(): string
    {
        return $this->period()->label;
    }

    /** @return array{tone: string, icon: string, title: string, body: string, url: ?string, cta: ?string} */
    private static function item(string $tone, string $icon, string $title, string $body, ?string $url, ?string $cta): array
    {
        return compact('tone', 'icon', 'title', 'body', 'url', 'cta');
    }

    private static function hour(int $hour): string
    {
        return ($hour % 12 === 0 ? 12 : $hour % 12).($hour < 12 ? ' a. m.' : ' p. m.');
    }

    /** Hora de Colombia (para el saludo). */
    public function greeting(): string
    {
        $hour = (int) now(Period::TIMEZONE)->format('G');

        return match (true) {
            $hour < 12 => 'Buenos días',
            $hour < 19 => 'Buenas tardes',
            default => 'Buenas noches',
        };
    }
}
