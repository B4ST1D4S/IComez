<?php

namespace App\Domain\Orders;

use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\ReviewPayment;
use App\Enums\DispatchAccessRole;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\SupplierConfirmationStatus;
use App\Enums\SupplierDispatchStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\SupplierConfirmation;
use App\Models\SupplierContact;
use App\Models\SupplierDispatch;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Notifications\SupplierDispatchCreated;
use App\Notifications\SupplierDispatchMail;
use App\Notifications\SupplierDispatchUpdated;
use App\Support\WhatsApp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Guías de los proveedores que despachan ellos mismos (D-36).
 *
 * - Se configura por proveedor y método de pago (p. ej. Viral Tech despacha el contra entrega).
 * - Al hacer el pedido se crea una guía por proveedor con los datos de su formulario: ciudad,
 *   cliente, dirección y barrio, celular, ID del producto, cantidad, valor a cobrar, empresa y notas.
 * - Se envía sola por correo; el panel avisa en la campana con el WhatsApp listo para enviar.
 * - El proveedor la gestiona en su mini módulo (enlace o portal) y el pedido avanza solo:
 *   aceptar confirma la existencia, despachar/entregar/novedad/devolución mueven la logística
 *   (cuando la guía cubre todo el pedido) y «Entregada» deja el pago «Por verificar».
 * - Cuando el proveedor transfiere lo recaudado, «Pagada por el proveedor» aprueba el pago y
 *   el pedido se completa solo.
 */
class SupplierDispatches
{
    public function __construct(
        private ChangeLogisticsStatus $logistics,
        private SupplierConfirmations $confirmations,
        private ReviewPayment $reviewPayment,
        private ChangeOrderStatus $orderStatus,
    ) {}

    /** Nombre de quien actúa desde un enlace personal («Juan (mensajero)»), para el historial. */
    private ?string $actorName = null;

    /** Quién actúa desde un enlace personal del proveedor (D-41). */
    public function actingAs(?string $name): static
    {
        $this->actorName = filled($name) ? Str::limit((string) $name, 80, '') : null;

        return $this;
    }

    /**
     * Resuelve un enlace del mini módulo: el general del proveedor (encargado) o el personal
     * de un contacto (encargado, pagos o mensajero). Null si no existe.
     *
     * @return array{supplier: Supplier, role: DispatchAccessRole, actor: ?string, contactId: ?int}|null
     */
    public static function resolveToken(string $token): ?array
    {
        if (strlen($token) !== 64) {
            return null;
        }

        $supplier = Supplier::withoutGlobalScopes()->with('organization')->where('dispatch_token', $token)->first();

        if ($supplier !== null) {
            return ['supplier' => $supplier, 'role' => DispatchAccessRole::Manager, 'actor' => null, 'contactId' => null];
        }

        $contact = SupplierContact::query()->where('dispatch_token', $token)->whereNotNull('dispatch_role')->first();
        $supplier = $contact === null ? null : Supplier::withoutGlobalScopes()->with('organization')->find($contact->supplier_id);

        if ($contact === null || $supplier === null) {
            return null;
        }

        $role = DispatchAccessRole::from((string) $contact->dispatch_role);

        return ['supplier' => $supplier, 'role' => $role, 'actor' => "{$contact->name} ({$role->shortLabel()})", 'contactId' => $contact->id];
    }

    /**
     * Crea las guías del pedido para los proveedores que despachan su método de pago.
     *
     * @return Collection<int, SupplierDispatch>
     */
    public function createFor(Order $order): Collection
    {
        $order->loadMissing('items');
        $offers = SupplierOffer::query()->with('supplier')->whereIn('id', $order->items->pluck('supplier_offer_id')->filter())->get()->keyBy('id');

        $groups = $order->items
            ->filter(fn (OrderItem $item) => $item->supplier_offer_id !== null && ($offers[$item->supplier_offer_id]->supplier ?? null)?->dispatchesFor($order->payment_method))
            ->groupBy(fn (OrderItem $item) => $offers[$item->supplier_offer_id]->supplier_id);

        if ($groups->isEmpty()) {
            return collect();
        }

        $organization = Organization::query()->findOrFail($order->organization_id);
        $coversWholeOrder = $groups->flatten()->count() === $order->items->count();
        $shippingAssigned = false;

        return $groups->map(function (Collection $items, int $supplierId) use ($order, $offers, $organization, $coversWholeOrder, &$shippingAssigned): SupplierDispatch {
            /** @var Supplier $supplier */
            $supplier = $offers[$items->first()->supplier_offer_id]->supplier;
            // El envío que pagó el cliente lo cobra quien entrega todo; si se reparte, lo maneja IComez.
            $shipping = $coversWholeOrder && ! $shippingAssigned ? (int) $order->shipping_fee : 0;
            $shippingAssigned = $shippingAssigned || $shipping > 0;

            $lines = $items->map(fn (OrderItem $item) => [
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'reference' => (string) ($offers[$item->supplier_offer_id]->supplier_reference ?: $item->sku),
                'name' => (string) $item->product_name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (int) $item->unit_price,
                'line_total' => (int) $item->line_total,
                // Lo que cobra el proveedor por la unidad; si no quedó en la línea, el costo de su oferta.
                'unit_cost' => (int) ($item->unit_cost ?? $offers[$item->supplier_offer_id]->cost ?? 0),
            ])->values()->all();

            $dispatch = SupplierDispatch::query()->firstOrNew(['order_id' => $order->id, 'supplier_id' => $supplierId]);
            // Una corrección manual del domicilio no se pisa si la guía se vuelve a generar.
            $fee = $dispatch->exists && $dispatch->delivery_fee_source === 'manual'
                ? ['fee' => $dispatch->delivery_fee, 'source' => 'manual']
                : $supplier->dispatchFeeFor($order->shipping_zone_id);
            $dispatch->fill([
                'payment_method' => $order->payment_method,
                'items' => $lines,
                'city' => (string) $order->shipping_zone_name,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'address' => $order->address,
                'neighborhood' => $order->neighborhood,
                'notes' => Str::limit(collect([$order->address_details, $order->customer_notes])->filter()->implode(' · '), 490, '') ?: null,
                'company_name' => $organization->name,
                'company_phone' => $organization->whatsapp_number,
                'amount_to_collect' => array_sum(array_column($lines, 'line_total')) + $shipping,
                'shipping_charged' => $shipping,
                'products_cost' => array_sum(array_map(fn (array $line) => $line['unit_cost'] * $line['quantity'], $lines)),
                'delivery_fee' => $fee['fee'],
                'delivery_fee_source' => $fee['source'],
            ]);

            if (! $dispatch->exists) {
                $dispatch->organization_id = $order->organization_id;
                $dispatch->status = SupplierDispatchStatus::Pending;
                $dispatch->sent_at = now();
                $dispatch->history = [$this->entry(null, SupplierDispatchStatus::Pending, null, 'sistema', "Guía creada con el pedido {$order->code}")];
            }

            $dispatch->save();
            $this->ensureToken($supplier);
            $this->notify($dispatch->setRelation('supplier', $supplier)->setRelation('order', $order));

            return $dispatch;
        })->values();
    }

    /**
     * Cambia el estado de la guía y mueve el pedido. $by = null cuando lo hace el proveedor
     * desde su enlace (queda como «Proveedor» en el historial).
     */
    public function transition(SupplierDispatch $dispatch, SupplierDispatchStatus $target, ?User $by, ?string $note = null, string $via = 'panel'): SupplierDispatch
    {
        $note = filled($note) ? Str::limit(trim((string) $note), 490, '') : null;

        if ($target->requiresNote() && $note === null) {
            throw new OrderRuleException('Escribe qué pasó (la nota es obligatoria).');
        }

        return DB::transaction(function () use ($dispatch, $target, $by, $note, $via): SupplierDispatch {
            /** @var SupplierDispatch $locked */
            $locked = SupplierDispatch::query()->whereKey($dispatch->id)->lockForUpdate()->with(['order', 'supplier'])->firstOrFail();
            $current = $locked->status;

            if (! in_array($target, $locked->nextStates(), true)) {
                throw new OrderRuleException("La guía está «{$current->getLabel()}»: no se puede pasar a «{$target->getLabel()}».");
            }

            if ($locked->order->status === OrderStatus::Cancelled && $target !== SupplierDispatchStatus::Cancelled) {
                throw new OrderRuleException('El pedido fue cancelado: no despaches esta guía.');
            }

            $locked->status = $target;
            $locked->last_note = $note ?? $locked->last_note;
            $stamp = ['accepted' => 'accepted_at', 'dispatched' => 'dispatched_at', 'delivered' => 'delivered_at', 'returned' => 'returned_at'][$target->value] ?? null;

            if ($stamp !== null) {
                $locked->{$stamp} = now();
            }

            // Se guarda antes de mover el pedido: la logística revisa que la guía ya esté despachada.
            $locked->save();
            $orderNote = $this->syncOrder($locked, $target, $by, $note);
            $locked->history = [...($locked->history ?? []), $this->entry($current, $target, $by, $via, collect([$note, $orderNote])->filter()->implode(' · ') ?: null)];
            $locked->save();

            $dispatch->setRawAttributes($locked->getAttributes(), true);

            if (in_array($target, [SupplierDispatchStatus::Incident, SupplierDispatchStatus::Rejected, SupplierDispatchStatus::Returned], true)) {
                $this->alertStaff($locked, $by, "{$target->getLabel()}: {$note}");
            }

            return $dispatch;
        });
    }

    /**
     * Solo anota algo en la guía sin cambiar su estado (quién recibe, punto seguro, hora
     * acordada…). Queda en el historial y avisa al equipo.
     */
    public function addNote(SupplierDispatch $dispatch, ?User $by, ?string $note, string $via = 'panel'): SupplierDispatch
    {
        $note = filled($note) ? Str::limit(trim((string) $note), 490, '') : null;

        if ($note === null) {
            throw new OrderRuleException('Escribe la nota.');
        }

        return DB::transaction(function () use ($dispatch, $by, $note, $via): SupplierDispatch {
            /** @var SupplierDispatch $locked */
            $locked = SupplierDispatch::query()->whereKey($dispatch->id)->lockForUpdate()->with(['order', 'supplier'])->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw new OrderRuleException("La guía está «{$locked->status->getLabel()}»: ya no recibe notas.");
            }

            $locked->last_note = $note;
            $locked->history = [...($locked->history ?? []), $this->entry($locked->status, $locked->status, $by, $via, $note)];
            $locked->save();
            $dispatch->setRawAttributes($locked->getAttributes(), true);
            $this->alertStaff($locked, $by, "Nota: {$note}");

            return $dispatch;
        });
    }

    /**
     * El proveedor avisa que ya transfirió lo de estas guías entregadas (D-40). Es un aviso con
     * observación obligatoria; el pago se aprueba solo cuando IComez confirma con `settle`.
     *
     * @param  iterable<SupplierDispatch>  $dispatches
     */
    public function reportPayment(iterable $dispatches, Supplier $supplier, ?User $by, ?string $note, string $via = 'enlace'): int
    {
        $note = filled($note) ? Str::limit(trim((string) $note), 490, '') : null;

        if ($note === null) {
            throw new OrderRuleException('Escribe la observación del pago: medio, referencia y fecha.');
        }

        $reported = collect();

        DB::transaction(function () use ($dispatches, $supplier, $by, $note, $via, $reported): void {
            foreach ($dispatches as $dispatch) {
                /** @var SupplierDispatch|null $locked */
                $locked = SupplierDispatch::query()->whereKey($dispatch->id)->where('supplier_id', $supplier->id)->lockForUpdate()->first();

                if ($locked === null || ! $locked->awaitsSettlement() || $locked->payment_reported_at !== null) {
                    continue;
                }

                $locked->forceFill([
                    'payment_reported_at' => now(),
                    'payment_report_note' => $note,
                    'history' => [...($locked->history ?? []), [...$this->entry($locked->status, $locked->status, $by, $via, "Reportó el pago a IComez: {$note}")]],
                ])->save();
                $reported->push($locked);
            }
        });

        if ($reported->isNotEmpty()) {
            $total = $reported->sum(fn (SupplierDispatch $dispatch) => $dispatch->amountForIcomez());
            $staff = User::query()->where('organization_id', $supplier->organization_id)->where('is_active', true)->get()
                ->filter(fn (User $user) => $user->can('payments.approve'));
            $first = $reported->first()->load(['order', 'supplier']);
            Notification::send($staff, new SupplierDispatchUpdated($first, "{$supplier->name} reportó que transfirió $".number_format($total, 0, ',', '.')
                ." de {$reported->count()} ".($reported->count() === 1 ? 'guía' : 'guías').": {$note}. Confírmalo en «Pagadas por el proveedor»."));
        }

        return $reported->count();
    }

    /**
     * El proveedor le pagó a IComez lo recaudado: se aprueba el pago de cada guía y el pedido
     * se completa solo (entregado y pagado). Solo quien aprueba pagos.
     *
     * @param  iterable<SupplierDispatch>  $dispatches
     */
    public function settle(iterable $dispatches, User $user, ?string $reference = null): int
    {
        if (! $user->can('payments.approve')) {
            throw new OrderRuleException('No tienes permiso para aprobar pagos.');
        }

        $settled = 0;

        foreach ($dispatches as $dispatch) {
            DB::transaction(function () use ($dispatch, $user, $reference, &$settled): void {
                /** @var SupplierDispatch $locked */
                $locked = SupplierDispatch::query()->whereKey($dispatch->id)->lockForUpdate()->with('payment')->firstOrFail();

                if (! $locked->awaitsSettlement()) {
                    return;
                }

                // Sin referencia escrita, se usa la observación que dejó el proveedor al reportar.
                $reference = filled($reference) ? $reference : $locked->payment_report_note;

                if ($locked->payment !== null && $locked->payment->status === PaymentRecordStatus::PendingReview) {
                    $this->reviewPayment->handle($locked->payment, true, $user, 'Pagado por el proveedor'.($reference ? " · {$reference}" : ''));
                }

                $locked->forceFill([
                    'settled_at' => now(),
                    'settled_by' => $user->id,
                    'settlement_reference' => $reference,
                    'history' => [...($locked->history ?? []), [
                        'at' => now()->toIso8601String(), 'from' => $locked->status->value, 'to' => $locked->status->value,
                        'by' => $user->name, 'via' => 'panel', 'note' => 'Pagada por el proveedor'.($reference ? " ({$reference})" : ''),
                    ]],
                ])->save();
                $settled++;
            });
        }

        return $settled;
    }

    /**
     * Corrige el domicilio de una guía puntual (barrio lejano, tarifa especial). Exige nota,
     * deja el valor anterior en el historial y no se permite si ya se liquidó con el proveedor.
     */
    public function changeDeliveryFee(SupplierDispatch $dispatch, int $fee, User $user, ?string $note): SupplierDispatch
    {
        $note = filled($note) ? Str::limit(trim((string) $note), 490, '') : null;

        if (! $user->can('orders.logistics')) {
            throw new OrderRuleException('No tienes permiso para corregir guías.');
        }

        if ($fee < 0 || $fee > 10_000_000) {
            throw new OrderRuleException('El domicilio debe estar entre $0 y $10.000.000.');
        }

        if ($note === null) {
            throw new OrderRuleException('Escribe por qué cambia el domicilio (la nota es obligatoria).');
        }

        return DB::transaction(function () use ($dispatch, $fee, $user, $note): SupplierDispatch {
            /** @var SupplierDispatch $locked */
            $locked = SupplierDispatch::query()->whereKey($dispatch->id)->lockForUpdate()->firstOrFail();

            if ($locked->settled_at !== null) {
                throw new OrderRuleException('Esta guía ya se liquidó con el proveedor: no se puede cambiar el domicilio.');
            }

            if (in_array($locked->status, [SupplierDispatchStatus::Cancelled, SupplierDispatchStatus::Returned], true)) {
                throw new OrderRuleException("La guía está «{$locked->status->getLabel()}»: no se cambia el domicilio.");
            }

            if ($locked->delivery_fee === $fee) {
                return $dispatch;
            }

            $cop = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
            $locked->forceFill([
                'delivery_fee' => $fee,
                'delivery_fee_source' => 'manual',
                'history' => [...($locked->history ?? []), [
                    'at' => now()->toIso8601String(), 'from' => $locked->status->value, 'to' => $locked->status->value,
                    'by' => $user->name, 'via' => 'panel',
                    'note' => "Domicilio {$cop($locked->delivery_fee)} → {$cop($fee)}: {$note}",
                ]],
            ])->save();

            $dispatch->setRawAttributes($locked->getAttributes(), true);

            return $dispatch;
        });
    }

    /** Mensaje con los campos del formulario del proveedor, listo para WhatsApp. */
    public function message(SupplierDispatch $dispatch): string
    {
        $products = collect($dispatch->items)->map(fn (array $item) => "• ID {$item['reference']} — {$item['name']} × {$item['quantity']}")->implode("\n");

        return implode("\n", [
            "*Guía {$dispatch->code}* · Pedido {$dispatch->order->code}",
            'CIUDAD: '.$dispatch->city,
            'NOMBRE DEL CLIENTE: '.$dispatch->customer_name,
            'DIRECCIÓN/BARRIO: '.$dispatch->address.($dispatch->neighborhood ? ', '.$dispatch->neighborhood : ''),
            ...($dispatch->order->hasDeliveryLocation() ? ['UBICACIÓN (GPS del cliente): '.$dispatch->order->deliveryMapUrl()] : []),
            'NÚMERO DEL CLIENTE: '.self::localPhone($dispatch->customer_phone),
            "ID DEL PRODUCTO / CANTIDAD:\n".$products,
            'VALOR A COBRAR: $'.number_format($dispatch->amount_to_collect, 0, ',', '.'),
            'NOMBRE DE TU EMPRESA: '.$dispatch->company_name,
            'NÚMERO DE EMPRESA: '.self::localPhone((string) $dispatch->company_phone),
            'NOTAS/NOVEDADES: '.($dispatch->notes ?: 'Sin novedad'),
            '',
            'Gestiona tus guías aquí: '.$this->link($dispatch->supplier),
        ]);
    }

    /**
     * Contactos del proveedor que pueden llevar guías: los que tienen acceso de mensajero y los
     * que aún no tienen acceso (al asignarlos reciben su enlace de mensajero). D-47.
     *
     * @return Collection<int, SupplierContact>
     */
    public static function couriers(Supplier $supplier): Collection
    {
        return SupplierContact::query()->where('supplier_id', $supplier->id)
            ->where(fn ($query) => $query->where('dispatch_role', DispatchAccessRole::Courier->value)->orWhereNull('dispatch_role'))
            ->orderByRaw('dispatch_role is null')->orderBy('name')->get();
    }

    /**
     * Opciones de la lista de mensajeros: los del proveedor («c:ID») y los mensajeros de IComez
     * («u:ID», usuarios con rol mensajero) que aún no están como contacto del proveedor.
     *
     * @return array{supplier: array<string, string>, icomez: array<string, string>}
     */
    public static function courierOptions(Supplier $supplier): array
    {
        $contacts = self::couriers($supplier);
        $emails = $contacts->pluck('email')->filter()->map(fn ($email) => mb_strtolower((string) $email))->all();

        $icomez = User::query()->role('courier')->where('organization_id', $supplier->organization_id)->where('is_active', true)->orderBy('name')->get()
            ->reject(fn (User $user) => in_array(mb_strtolower((string) $user->email), $emails, true));

        return [
            'supplier' => $contacts->mapWithKeys(fn (SupplierContact $contact) => ['c:'.$contact->id => $contact->name])->all(),
            'icomez' => $icomez->mapWithKeys(fn (User $user) => ['u:'.$user->id => $user->name])->all(),
        ];
    }

    /**
     * Convierte la opción elegida en el contacto mensajero del proveedor. Un mensajero de IComez
     * queda como contacto del proveedor (mismo correo) para tener su enlace personal de guías.
     */
    public function courierFromChoice(Supplier $supplier, ?string $choice): ?int
    {
        if (blank($choice)) {
            return null;
        }

        [$kind, $id] = array_pad(explode(':', (string) $choice, 2), 2, '');

        if ($kind === 'u') {
            $user = User::query()->role('courier')->where('organization_id', $supplier->organization_id)->where('is_active', true)->find((int) $id);

            if ($user === null) {
                throw new OrderRuleException('Ese mensajero de IComez no está disponible.');
            }

            $contact = $supplier->contacts()->whereRaw('lower(email) = ?', [mb_strtolower((string) $user->email)])->first()
                ?? $supplier->contacts()->create([
                    'name' => $user->name,
                    'position' => 'Mensajero de IComez',
                    'email' => $user->email,
                    'whatsapp' => filled($user->phone) ? CheckoutData::normalizePhone((string) $user->phone) : null,
                    'dispatch_role' => DispatchAccessRole::Courier->value,
                ]);

            return $contact->id;
        }

        return (int) ($kind === 'c' ? $id : $choice);
    }

    /** Crea un mensajero en un paso (nombre + celular) con su enlace personal listo. */
    public function addCourier(Supplier $supplier, ?string $name, ?string $phone): SupplierContact
    {
        $name = trim((string) $name);
        $normalized = filled($phone) ? CheckoutData::normalizePhone((string) $phone) : null;

        if ($name === '') {
            throw new OrderRuleException('Escribe el nombre del mensajero.');
        }

        if ($normalized === null) {
            throw new OrderRuleException('Escribe un celular válido del mensajero (10 dígitos).');
        }

        return $supplier->contacts()->create([
            'name' => Str::limit($name, 120, ''),
            'position' => 'Mensajero',
            'whatsapp' => $normalized,
            'dispatch_role' => DispatchAccessRole::Courier->value,
        ]);
    }

    /** Asigna (o quita, con null) el mensajero de la guía y lo deja en el historial. */
    public function assignCourier(SupplierDispatch $dispatch, ?int $contactId, ?User $by, string $via = 'panel'): SupplierDispatch
    {
        return DB::transaction(function () use ($dispatch, $contactId, $by, $via): SupplierDispatch {
            /** @var SupplierDispatch $locked */
            $locked = SupplierDispatch::query()->whereKey($dispatch->id)->lockForUpdate()->with(['order', 'supplier'])->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw new OrderRuleException("La guía está «{$locked->status->getLabel()}»: ya no cambia de mensajero.");
            }

            $courier = $contactId === null ? null : SupplierContact::query()->where('supplier_id', $locked->supplier_id)->find($contactId);

            if ($contactId !== null && $courier === null) {
                throw new OrderRuleException('Ese mensajero no es de este proveedor.');
            }

            // Un contacto sin acceso recibe el de mensajero al asignarle su primera guía.
            if ($courier !== null && blank($courier->dispatch_role)) {
                $courier->update(['dispatch_role' => DispatchAccessRole::Courier->value]);
            }

            if ($locked->courier_contact_id === $courier?->id) {
                return $dispatch;
            }

            $note = $courier !== null ? "Mensajero asignado: {$courier->name}" : 'Sin mensajero asignado';
            $locked->courier_contact_id = $courier?->id;
            $locked->history = [...($locked->history ?? []), $this->entry($locked->status, $locked->status, $by, $via, $note)];
            $locked->save();
            $dispatch->setRawAttributes($locked->getAttributes(), true);
            $dispatch->unsetRelation('courier');
            $this->alertStaff($locked, $by, $note);

            return $dispatch;
        });
    }

    /** Guía para el mensajero: los mismos datos (sin costos) y su enlace personal para marcar la entrega. */
    public function courierMessage(SupplierDispatch $dispatch): string
    {
        $courier = $dispatch->courier;
        $link = $courier?->dispatchLink() ?? $this->link($dispatch->supplier);
        $lines = explode("\n", $this->message($dispatch));
        array_pop($lines);

        return implode("\n", [
            ...($courier !== null ? ["Hola {$courier->name}, te asignamos esta entrega:", ''] : []),
            ...$lines,
            'Marca Despachada, Entregada o Novedad aquí: '.$link,
        ]);
    }

    /** WhatsApp del mensajero asignado con la guía lista para enviar (null si no tiene celular). */
    public function courierWhatsappLink(SupplierDispatch $dispatch): ?string
    {
        $courier = $dispatch->courier;
        $phone = null;

        foreach ([$courier?->whatsapp, $courier?->phone] as $number) {
            if ($phone === null && filled($number)) {
                $phone = CheckoutData::normalizePhone((string) $number);
            }
        }

        return $phone === null ? null : WhatsApp::link($phone, $this->courierMessage($dispatch));
    }

    /** WhatsApp del contacto del proveedor con la guía lista para enviar. */
    public function whatsappLink(SupplierDispatch $dispatch): ?string
    {
        $phone = self::supplierPhone($dispatch->supplier);

        return $phone === null ? null : WhatsApp::link($phone, $this->message($dispatch));
    }

    /** Enlace secreto del mini módulo de guías del proveedor. */
    public function link(Supplier $supplier): string
    {
        return route('supplier.dispatches', $this->ensureToken($supplier));
    }

    /** Genera el enlace de guías si no existe; con $renew lo cambia (el anterior deja de servir). */
    public function ensureToken(Supplier $supplier, bool $renew = false): string
    {
        if ($renew || blank($supplier->dispatch_token)) {
            $supplier->forceFill(['dispatch_token' => Str::random(64)])->save();
        }

        return (string) $supplier->dispatch_token;
    }

    /** Celular del contacto principal (o el primero con WhatsApp/teléfono) en formato 57 + 10 dígitos. */
    public static function supplierPhone(Supplier $supplier): ?string
    {
        $contacts = $supplier->contacts()->orderByDesc('is_primary')->get();

        foreach ($contacts as $contact) {
            foreach ([$contact->whatsapp, $contact->phone] as $number) {
                if (filled($number) && ($normalized = CheckoutData::normalizePhone((string) $number)) !== null) {
                    return $normalized;
                }
            }
        }

        return null;
    }

    public static function supplierEmail(Supplier $supplier): ?string
    {
        return $supplier->contacts()->orderByDesc('is_primary')->whereNotNull('email')->where('email', '!=', '')->value('email');
    }

    private static function localPhone(string $phone): string
    {
        return str_starts_with($phone, '57') && strlen($phone) === 12 ? substr($phone, 2) : $phone;
    }

    /** Correo al proveedor (automático) y aviso en la campana del panel con el WhatsApp listo. */
    private function notify(SupplierDispatch $dispatch): void
    {
        $email = self::supplierEmail($dispatch->supplier);

        if ($email !== null && $dispatch->email_sent_at === null) {
            Notification::route('mail', $email)->notify((new SupplierDispatchMail($dispatch->id))->afterCommit());
            $dispatch->forceFill(['email_sent_at' => now()])->save();
        }

        $staff = User::query()->where('organization_id', $dispatch->organization_id)->where('is_active', true)->get()
            ->filter(fn (User $user) => $user->can('orders.logistics'));

        Notification::send($staff, new SupplierDispatchCreated($dispatch, $this->whatsappLink($dispatch), $email !== null));
    }

    /** Campana del panel para quien gestiona la logística (menos quien hizo el cambio). */
    private function alertStaff(SupplierDispatch $dispatch, ?User $by, string $message): void
    {
        $staff = User::query()->where('organization_id', $dispatch->organization_id)->where('is_active', true)
            ->when($by !== null, fn ($query) => $query->whereKeyNot($by->id))->get()
            ->filter(fn (User $user) => $user->can('orders.logistics'));

        Notification::send($staff, new SupplierDispatchUpdated($dispatch, $message));
    }

    /** Lleva el pedido al estado que corresponde. Devuelve una nota si no se pudo. */
    private function syncOrder(SupplierDispatch $dispatch, SupplierDispatchStatus $target, ?User $by, ?string $note): ?string
    {
        $order = $dispatch->order;
        $label = "Guía {$dispatch->code} ({$dispatch->supplier->name})";

        try {
            if (in_array($target, [SupplierDispatchStatus::Accepted, SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered], true)) {
                $this->confirmStock($dispatch, true, $by);
            }

            if ($target === SupplierDispatchStatus::Rejected) {
                $this->confirmStock($dispatch, false, $by, $note);

                return null;
            }

            if ($target === SupplierDispatchStatus::Delivered) {
                $this->registerCollection($dispatch->setRelation('order', $order->refresh()));
            }

            if (! $this->coversWholeOrder($dispatch)) {
                return null;
            }

            // La logística es toda del proveedor (D-44): si ya aceptó, despachó o entregó todo el
            // pedido, el pedido queda confirmado aunque falte la confirmación de existencias.
            if (in_array($target, [SupplierDispatchStatus::Accepted, SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered], true)
                && $order->refresh()->status === OrderStatus::Pending) {
                $this->orderStatus->applyAutomatically($order, OrderStatus::Confirmed, $by, "Automático: {$label} — el proveedor despacha todo el pedido");
            }

            $path = match ($target) {
                SupplierDispatchStatus::Dispatched => [LogisticsStatus::Preparing, LogisticsStatus::Dispatched],
                SupplierDispatchStatus::Delivered => [LogisticsStatus::Preparing, LogisticsStatus::Dispatched, LogisticsStatus::Delivered],
                // Novedad antes de salir (llamada previa): el pedido no se marca despachado.
                SupplierDispatchStatus::Incident => $dispatch->dispatched_at === null ? []
                    : [LogisticsStatus::Preparing, LogisticsStatus::Dispatched, LogisticsStatus::Incident],
                SupplierDispatchStatus::Returned => [LogisticsStatus::Incident, LogisticsStatus::Returned],
                default => [],
            };

            foreach ($path as $step) {
                $order->refresh();

                if ($order->logistics_status === $step || ! $order->logistics_status->canTransitionTo($step)) {
                    continue;
                }

                $this->logistics->apply($order, $step, $by, $step === end($path) ? "{$label}: ".($note ?? $target->getLabel()) : "Automático: {$label}");
            }
        } catch (OrderRuleException $exception) {
            return 'El pedido no se movió: '.$exception->getMessage();
        }

        return null;
    }

    /** Aceptar la guía = el proveedor confirma la existencia (confirma el pedido si es el último). */
    private function confirmStock(SupplierDispatch $dispatch, bool $available, ?User $by, ?string $note = null): void
    {
        $confirmation = SupplierConfirmation::query()->where('order_id', $dispatch->order_id)->where('supplier_id', $dispatch->supplier_id)->first();

        // Si el equipo ya confirmó o canceló el pedido, no hay nada que responder.
        if ($confirmation === null || $confirmation->status === SupplierConfirmationStatus::Confirmed || $dispatch->order->refresh()->status !== OrderStatus::Pending) {
            return;
        }

        $availability = collect($confirmation->items)->mapWithKeys(fn (array $item) => [$item['order_item_id'] => $available])->all();
        $this->confirmations->respond($confirmation, $availability, 'guide', $by, $note);
    }

    /** «Entregada»: queda el pago «Por verificar: lo cobró el proveedor» hasta que le pague a IComez. */
    private function registerCollection(SupplierDispatch $dispatch): void
    {
        $order = $dispatch->order;
        $amount = min($dispatch->amount_to_collect, $order->balanceToCollect());

        if ($dispatch->payment_id !== null || $amount <= 0) {
            return;
        }

        $payment = new Payment;
        $payment->forceFill([
            'organization_id' => $order->organization_id,
            'order_id' => $order->id,
            'method' => $dispatch->payment_method === PaymentMethod::CashOnDelivery ? PaymentMethod::CashOnDelivery : $dispatch->payment_method,
            'amount' => $amount,
            'reference' => "Lo cobró {$dispatch->supplier->name} (guía {$dispatch->code})",
            'paid_at' => now(),
            'source' => 'supplier',
        ])->save();

        $dispatch->payment_id = $payment->id;
    }

    private function coversWholeOrder(SupplierDispatch $dispatch): bool
    {
        return count($dispatch->items) === $dispatch->order->items()->count();
    }

    /** @return array{at: string, from: ?string, to: string, by: ?string, via: string, note: ?string} */
    private function entry(?SupplierDispatchStatus $from, SupplierDispatchStatus $to, ?User $by, string $via, ?string $note): array
    {
        return [
            'at' => now()->toIso8601String(),
            'from' => $from?->value,
            'to' => $to->value,
            'by' => $by !== null ? $by->name : ($via === 'sistema' ? 'Sistema' : ($this->actorName ?? 'Proveedor')),
            'via' => $via,
            'note' => $note,
        ];
    }
}
