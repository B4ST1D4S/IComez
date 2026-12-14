<?php

namespace App\Domain\Orders;

use App\Domain\CatalogSync\ExternalProduct;
use App\Domain\CatalogSync\TreintaClient;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\StockCheckers\StockCheckerRegistry;
use App\Domain\Orders\StockCheckers\StockCheckFailed;
use App\Enums\AvailabilityStatus;
use App\Enums\FulfillmentSource;
use App\Enums\OrderStatus;
use App\Enums\SupplierConfirmationStatus;
use App\Models\CatalogSource;
use App\Models\CatalogSourceItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\SupplierConfirmation;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Support\WhatsApp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Confirmación de existencia con el proveedor (ADR-018). El catálogo dice qué publica el
 * proveedor, no qué tiene: cada pedido con productos suyos se le consulta.
 * - Al crear el pedido se abre una consulta por proveedor con un enlace secreto que vence.
 * - El proveedor responde con un toque por producto («Sí hay» / «No hay»), sin cuenta.
 *   Solo ve referencias y cantidades: ni precios de venta ni datos del cliente.
 * - Si todos confirman, el pedido pasa solo a «Confirmado». Si falta algo, queda pendiente
 *   con alerta para el equipo.
 * - Lo que sale completo del stock propio se confirma solo.
 * - Proveedor en modo «api» con integración conectada: si su API confirma todo, no se le
 *   pregunta (ajustable en la ficha del proveedor).
 * - Proveedor en modo «catalog» (dice que lo publicado tiene existencias): si cada producto
 *   sigue disponible en su catálogo y alcanza la cantidad reportada, se confirma solo. Si
 *   algo no está publicado o no alcanza, se le pregunta por el enlace como siempre.
 */
class SupplierConfirmations
{
    public function __construct(private ChangeOrderStatus $changeStatus, private StockCheckerRegistry $checkers) {}

    /**
     * Abre (o actualiza) las consultas del pedido. Idempotente: si se suman productos,
     * vuelve a preguntar solo al proveedor afectado.
     *
     * @return Collection<int, SupplierConfirmation>
     */
    public function requestFor(Order $order): Collection
    {
        $order->loadMissing('items');
        $groups = $this->supplierGroups($order);

        if ($groups->isEmpty()) {
            if ($order->status === OrderStatus::Pending && $order->items->isNotEmpty()) {
                $this->changeStatus->applyAutomatically($order, OrderStatus::Confirmed, null, 'Automático: todo sale del stock propio');
            }

            return new Collection;
        }

        $hours = max(1, (int) Organization::query()->whereKey($order->organization_id)->value('supplier_confirmation_hours') ?: 24);

        return $groups->map(function (array $items, int $supplierId) use ($order, $hours): SupplierConfirmation {
            $confirmation = SupplierConfirmation::query()->where('order_id', $order->id)->where('supplier_id', $supplierId)->first();
            $known = collect($confirmation->items ?? [])->keyBy('order_item_id');
            $hasNewItems = collect($items)->contains(fn (array $item) => ! $known->has($item['order_item_id']));

            if ($confirmation !== null && ! $hasNewItems) {
                return $confirmation;
            }

            $confirmation ??= new SupplierConfirmation;
            $confirmation->forceFill([
                'organization_id' => $order->organization_id,
                'order_id' => $order->id,
                'supplier_id' => $supplierId,
                'token' => Str::random(64),
                'status' => SupplierConfirmationStatus::Pending,
                'items' => $items,
                'requested_at' => now(),
                'expires_at' => now()->addHours($hours),
                'responded_at' => null,
                'responded_via' => null,
                'responded_by' => null,
            ])->save();

            $this->tryCatalog($confirmation);
            $this->tryApi($confirmation);

            return $confirmation;
        })->values();
    }

    /** ¿Se confirma solo? (ficha del proveedor). */
    public const MODES = [
        'catalog' => 'Sí: si está en su catálogo, hay existencias (se confirma solo)',
        'ask' => 'No: preguntarle siempre, aunque esté en su catálogo',
        'api' => 'Por su API (si está conectada)',
    ];

    /** Cómo se le pregunta cuando hay que preguntar (ficha del proveedor). */
    public const CHANNELS = [
        'link' => 'WhatsApp con el enlace de IComez (marca uno a uno o todo disponible)',
        'whatsapp' => 'Solo mensaje de WhatsApp (responde en el chat; el equipo lo registra)',
        'none' => 'No aplica (por ningún medio)',
    ];

    /**
     * Proveedor en modo «catalog»: lo publicado en su catálogo tiene existencias. Se confirma
     * solo si cada producto sigue activo y disponible en su catálogo y la cantidad pedida no
     * supera la que reporta. Si el catálogo se puede consultar en vivo (Treinta), se revisa la
     * ficha de cada producto pedido en ese momento; si la consulta falla, se usa lo de la última
     * sincronización. Si algo no cuadra, la consulta queda para el enlace.
     */
    private function tryCatalog(SupplierConfirmation $confirmation): void
    {
        if ($confirmation->supplier->stock_confirmation_mode !== 'catalog' || $confirmation->status !== SupplierConfirmationStatus::Pending) {
            return;
        }

        $offerIds = OrderItem::query()->whereIn('id', array_column($confirmation->items, 'order_item_id'))->pluck('supplier_offer_id', 'id');
        $offers = SupplierOffer::query()->whereIn('id', $offerIds->filter())->get()->keyBy('id');

        $quantities = [];

        foreach ($confirmation->items as $item) {
            $offerId = $offerIds->get($item['order_item_id']);
            $quantities[$offerId] = ($quantities[$offerId] ?? 0) + $item['quantity'];
        }

        foreach ($quantities as $offerId => $quantity) {
            $offer = $offers->get($offerId);

            if (! $offer instanceof SupplierOffer || ! $offer->is_active || $offer->supplier_id !== $confirmation->supplier_id) {
                return;
            }

            $live = $this->liveCatalogProduct($offer);

            $published = $live !== null
                ? $live->isAvailable() && ($live->reportedQuantity === null || $live->reportedQuantity >= $quantity)
                : in_array($offer->availability_status, [AvailabilityStatus::ReportedAvailable, AvailabilityStatus::Confirmed], true)
                    && ($offer->reported_quantity === null || $offer->reported_quantity >= $quantity);

            if (! $published) {
                return;
            }
        }

        $this->respond($confirmation, collect($confirmation->items)->mapWithKeys(fn (array $item) => [$item['order_item_id'] => true])->all(), 'catalog');
    }

    /** Ficha del producto consultada en vivo en el catálogo del proveedor (solo Treinta), o null. */
    private function liveCatalogProduct(SupplierOffer $offer): ?ExternalProduct
    {
        if ($offer->catalog_source_id === null) {
            return null;
        }

        $source = CatalogSource::query()->find($offer->catalog_source_id);
        $externalId = CatalogSourceItem::query()->where('supplier_offer_id', $offer->id)->value('external_id');

        if ($source?->provider !== CatalogSource::PROVIDER_TREINTA || ! is_string($externalId)) {
            return null;
        }

        return app(TreintaClient::class)->liveProduct($source, $externalId);
    }

    /**
     * Proveedor en modo «api» con integración conectada: si su API confirma todo, se
     * confirma solo. Si algo falta o la API falla, la consulta queda para el enlace.
     */
    private function tryApi(SupplierConfirmation $confirmation): void
    {
        $supplier = $confirmation->supplier;

        if ($supplier->stock_confirmation_mode !== 'api' || $confirmation->status !== SupplierConfirmationStatus::Pending || ($checker = $this->checkers->for($supplier)) === null) {
            return;
        }

        $quantities = [];

        foreach ($confirmation->items as $item) {
            if (blank($item['reference'])) {
                return;
            }

            $quantities[(string) $item['reference']] = ($quantities[(string) $item['reference']] ?? 0) + $item['quantity'];
        }

        try {
            $stock = $checker->check($supplier, $quantities);
        } catch (StockCheckFailed $exception) {
            report($exception);

            return;
        }

        $allAvailable = collect($quantities)->keys()->every(fn (string $reference) => ($stock[$reference] ?? false) === true);

        if ($allAvailable) {
            $this->respond($confirmation, collect($confirmation->items)->mapWithKeys(fn (array $item) => [$item['order_item_id'] => true])->all(), 'api');
        }
    }

    /**
     * Registra la respuesta del proveedor (por su enlace o en el panel).
     *
     * @param  array<int, bool>  $availability  order_item_id => hay existencia
     */
    public function respond(SupplierConfirmation $confirmation, array $availability, string $via, ?User $by = null, ?string $note = null, ?string $ip = null): SupplierConfirmation
    {
        if ($via === 'panel' && ! ($by?->can('orders.manage') ?? false)) {
            throw new OrderRuleException('No tienes permiso para registrar la respuesta del proveedor.');
        }

        return DB::transaction(function () use ($confirmation, $availability, $via, $by, $note, $ip): SupplierConfirmation {
            /** @var SupplierConfirmation $locked */
            $locked = SupplierConfirmation::query()->whereKey($confirmation->id)->lockForUpdate()->firstOrFail();
            $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();

            if ($via === 'link' && $locked->isExpired()) {
                throw new OrderRuleException('Este enlace ya venció. IComez te enviará uno nuevo si hace falta.');
            }

            if ($order->status !== OrderStatus::Pending) {
                throw new OrderRuleException('Este pedido ya fue '.mb_strtolower($order->status->getLabel()).'; no hace falta responder.');
            }

            $items = array_map(function (array $item) use ($availability): array {
                if (! array_key_exists($item['order_item_id'], $availability)) {
                    throw new OrderRuleException('Responde «Sí hay» o «No hay» para cada producto.');
                }

                return [...$item, 'available' => (bool) $availability[$item['order_item_id']]];
            }, $locked->items);

            $available = count(array_filter($items, fn (array $item) => $item['available']));
            $status = match (true) {
                $available === count($items) => SupplierConfirmationStatus::Confirmed,
                $available === 0 => SupplierConfirmationStatus::Unavailable,
                default => SupplierConfirmationStatus::Partial,
            };

            if ($locked->status !== $status && ! $locked->status->canTransitionTo($status)) {
                throw new OrderRuleException('Esta consulta ya fue respondida.');
            }

            $locked->forceFill([
                'items' => $items,
                'status' => $status,
                'responded_at' => now(),
                'responded_via' => $via,
                'responded_by' => $by?->id,
                'response_note' => filled($note) ? Str::limit(trim((string) $note), 250, '') : null,
                'responder_ip' => $ip,
            ])->save();

            OrderHistory::record($order, 'supplier', null, $status->value, $by,
                $locked->supplier->name.match ($via) {
                    'link' => ' respondió por su enlace',
                    'api' => ': existencia consultada en su API',
                    'catalog' => ': confirmado por su catálogo (lo publicado tiene existencias)',
                    'guide' => ' respondió en su guía de despacho',
                    default => ' (respuesta registrada en el panel)',
                });

            $pending = SupplierConfirmation::query()->where('order_id', $order->id)
                ->where('status', '!=', SupplierConfirmationStatus::Confirmed->value)->exists();

            if (! $pending) {
                $this->changeStatus->applyAutomatically($order, OrderStatus::Confirmed, $by, 'Automático: el proveedor confirmó la existencia');
            }

            $confirmation->setRawAttributes($locked->getAttributes(), true);

            return $confirmation;
        });
    }

    /** Nuevo enlace (por ejemplo, si venció) sin perder lo consultado. */
    public function renew(SupplierConfirmation $confirmation): SupplierConfirmation
    {
        $hours = max(1, (int) Organization::query()->whereKey($confirmation->organization_id)->value('supplier_confirmation_hours') ?: 24);
        $confirmation->forceFill(['token' => Str::random(64), 'expires_at' => now()->addHours($hours)])->save();

        return $confirmation;
    }

    /**
     * Mensaje de WhatsApp para el proveedor: con el enlace de la página donde está pendiente
     * la confirmación, o solo la lista para que responda en el chat (según su ficha).
     */
    public static function whatsappMessage(SupplierConfirmation $confirmation): string
    {
        $lines = collect($confirmation->items)
            ->map(fn (array $item) => "• {$item['quantity']} × {$item['name']}".($item['reference'] ? " (ref. {$item['reference']})" : ''))
            ->implode("\n");

        if ($confirmation->supplier->stock_question_channel === 'whatsapp') {
            return "Hola {$confirmation->supplier->name}, te escribe IComez. ¿Tienes disponible?\n\n{$lines}\n\n"
                ."Respóndenos por aquí qué tienes y qué no. Pedido {$confirmation->order->code}. ¡Gracias!";
        }

        return "Hola {$confirmation->supplier->name}, te escribe IComez. ¿Tienes disponible?\n\n{$lines}\n\n"
            ."Respóndenos con un toque aquí (no necesitas cuenta):\n{$confirmation->publicUrl()}\n\nPedido {$confirmation->order->code}. ¡Gracias!";
    }

    /** Enlace wa.me al WhatsApp del proveedor (contacto principal), o null si no tiene o no se le pregunta. */
    public static function whatsappLink(SupplierConfirmation $confirmation): ?string
    {
        if ($confirmation->supplier->stock_question_channel === 'none') {
            return null;
        }

        $contact = $confirmation->supplier->primaryContact ?? $confirmation->supplier->contacts()->first();
        $number = $contact?->whatsapp ?: $contact?->phone;

        return WhatsApp::link($number !== null ? self::colombian($number) : null, self::whatsappMessage($confirmation));
    }

    /**
     * Productos del pedido que salen del proveedor, agrupados por proveedor.
     *
     * @return Collection<int, list<array{order_item_id: int, name: string, reference: ?string, quantity: int, available: null}>>
     */
    private function supplierGroups(Order $order): Collection
    {
        $offers = SupplierOffer::query()->whereIn('id', $order->items->pluck('supplier_offer_id')->filter())->get()->keyBy('id');

        /** @var array<int, list<array{order_item_id: int, name: string, reference: ?string, quantity: int, available: null}>> $groups */
        $groups = [];

        foreach ($order->items as $item) {
            $offer = $item->supplier_offer_id !== null ? $offers->get($item->supplier_offer_id) : null;

            if ($item->fulfillment_source !== FulfillmentSource::Supplier || ! $offer instanceof SupplierOffer) {
                continue;
            }

            $groups[$offer->supplier_id][] = [
                'order_item_id' => $item->id,
                'name' => (string) ($offer->supplier_product_name ?: $item->product_name),
                'reference' => $offer->supplier_reference,
                'quantity' => $item->quantity,
                'available' => null,
            ];
        }

        return collect($groups);
    }

    private static function colombian(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        return strlen($digits) === 10 ? '57'.$digits : $digits;
    }
}
