<?php

namespace App\Livewire\Supplier;

use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierDispatches;
use App\Enums\DispatchAccessRole;
use App\Enums\SupplierDispatchStatus;
use App\Livewire\Concerns\LoadsMoreOnScroll;
use App\Models\Supplier;
use App\Models\SupplierDispatch;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mini módulo de guías del proveedor (D-36). Entra con su enlace secreto (sin cuenta) o con
 * su usuario del portal. Ve solo sus guías: datos de entrega, lo que cobra, su costo, su
 * domicilio y lo que le transfiere a IComez, con el historial por estado. Marca Aceptar,
 * Despachada, Entregada, Novedad o Devuelta y el pedido de IComez avanza solo.
 */
#[Layout('layouts::supplier')]
#[Title('Mis guías')]
class DispatchGuides extends Component
{
    use LoadsMoreOnScroll, WithPagination;

    public const PER_PAGE = 20;

    /** Pestañas: estados que agrupa cada una. */
    public const TABS = [
        'open' => ['label' => 'Por despachar', 'statuses' => ['pending', 'accepted']],
        'dispatched' => ['label' => 'Despachadas', 'statuses' => ['dispatched']],
        'incident' => ['label' => 'Novedad', 'statuses' => ['incident']],
        'to_pay' => ['label' => 'Entregadas por pagar', 'statuses' => ['delivered']],
        'paid' => ['label' => 'Pagadas a IComez', 'statuses' => ['delivered']],
        'closed' => ['label' => 'Devueltas y canceladas', 'statuses' => ['returned', 'rejected', 'cancelled']],
    ];

    #[Locked]
    public ?string $token = null;

    #[Url(as: 'ver')]
    public string $tab = 'open';

    /** @var array<int|string, string> */
    public array $notes = [];

    public ?string $status = null;

    public ?string $problem = null;

    /**
     * Guías entregadas que el proveedor marca como ya transferidas.
     *
     * @var list<int|string>
     */
    public array $selected = [];

    /** Observación del pago: medio, referencia, fecha. */
    public string $paymentNote = '';

    /** Guía en la que se está creando un mensajero nuevo (formulario en línea, D-47). */
    public ?int $addingCourierFor = null;

    public string $newCourierName = '';

    public string $newCourierPhone = '';

    public function mount(?string $token = null): void
    {
        $this->token = $token;
        $this->supplier();

        if (! in_array($this->tab, $this->access()->tabs(), true)) {
            $this->tab = $this->access()->tabs()[0];
        }
    }

    /** Qué puede hacer quien entra (D-41): encargado, pagos o mensajero. Con usuario = encargado. */
    public function access(): DispatchAccessRole
    {
        return $this->resolved()['role'] ?? DispatchAccessRole::Manager;
    }

    /** @var array{supplier: Supplier, role: DispatchAccessRole, actor: ?string, contactId: ?int}|false|null */
    private array|false|null $resolvedToken = null;

    /** @return array{supplier: Supplier, role: DispatchAccessRole, actor: ?string, contactId: ?int}|null */
    private function resolved(): ?array
    {
        if ($this->token === null) {
            return null;
        }

        $this->resolvedToken ??= SupplierDispatches::resolveToken($this->token) ?? false;

        return $this->resolvedToken ?: null;
    }

    /** Servicio con el nombre de quien actúa desde su enlace personal, para el historial. */
    private function service(SupplierDispatches $dispatches): SupplierDispatches
    {
        return $dispatches->actingAs($this->resolved()['actor'] ?? null);
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, $this->access()->tabs(), true)) {
            $this->tab = $this->access()->tabs()[0];
        }

        $this->resetPage();

        $this->resetLoadedChunks();
    }

    public function move(int $dispatchId, string $target, SupplierDispatches $dispatches): void
    {
        $this->status = $this->problem = null;
        $supplier = $this->supplier();
        $state = SupplierDispatchStatus::tryFrom($target);
        $dispatch = SupplierDispatch::query()->where('supplier_id', $supplier->id)->find($dispatchId);

        if ($state === null || $dispatch === null || in_array($state, [SupplierDispatchStatus::Pending, SupplierDispatchStatus::Cancelled], true) || ! $this->access()->canMoveTo($state)) {
            $this->problem = 'Esa guía no está disponible.';

            return;
        }

        try {
            $this->service($dispatches)->transition($dispatch, $state, $this->portalUser(), $this->notes[$dispatchId] ?? null, $this->token !== null ? 'enlace' : 'portal');
        } catch (OrderRuleException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        unset($this->notes[$dispatchId]);
        $this->status = "Guía {$dispatch->code}: «{$state->getLabel()}». IComez ya lo ve.";
    }

    /** Deja una nota sin cambiar el estado (quién recibe, punto seguro, hora acordada…). */
    public function annotate(int $dispatchId, SupplierDispatches $dispatches): void
    {
        $this->status = $this->problem = null;
        $dispatch = SupplierDispatch::query()->where('supplier_id', $this->supplier()->id)->find($dispatchId);

        if ($dispatch === null || ! $this->access()->canAnnotate()) {
            $this->problem = 'Esa guía no está disponible.';

            return;
        }

        try {
            $this->service($dispatches)->addNote($dispatch, $this->portalUser(), $this->notes[$dispatchId] ?? null, $this->token !== null ? 'enlace' : 'portal');
        } catch (OrderRuleException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        unset($this->notes[$dispatchId]);
        $this->status = "Guía {$dispatch->code}: nota guardada. IComez ya la ve.";
    }

    /** Asigna o cambia el mensajero de la guía desde la lista (solo el encargado). */
    public function assignCourier(int $dispatchId, ?string $contactId, SupplierDispatches $dispatches): void
    {
        if ($contactId === 'new') {
            $this->addingCourierFor = $dispatchId;

            return;
        }

        $this->status = $this->problem = null;
        $dispatch = $this->managedGuide($dispatchId);

        if ($dispatch === null) {
            return;
        }

        try {
            $courierId = $this->service($dispatches)->courierFromChoice($this->supplier(), $contactId);
            $this->service($dispatches)->assignCourier($dispatch, $courierId, $this->portalUser(), $this->via());
        } catch (OrderRuleException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        $dispatch->load('courier');
        $this->status = $dispatch->courier !== null
            ? "Guía {$dispatch->code}: mensajero {$dispatch->courier->name}. Envíale la guía por WhatsApp."
            : "Guía {$dispatch->code}: sin mensajero.";
    }

    /** Crea el mensajero (nombre + celular) y lo asigna a la guía en el mismo paso. */
    public function addCourier(SupplierDispatches $dispatches): void
    {
        $this->status = $this->problem = null;
        $dispatch = $this->addingCourierFor !== null ? $this->managedGuide($this->addingCourierFor) : null;

        if ($dispatch === null) {
            return;
        }

        try {
            $courier = $this->service($dispatches)->addCourier($this->supplier(), $this->newCourierName, $this->newCourierPhone);
            $this->service($dispatches)->assignCourier($dispatch, $courier->id, $this->portalUser(), $this->via());
        } catch (OrderRuleException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        $this->reset('addingCourierFor', 'newCourierName', 'newCourierPhone');
        $this->status = "Mensajero {$courier->name} creado y asignado a {$dispatch->code}. Envíale la guía por WhatsApp.";
    }

    /** Abre el formulario rápido de mensajero nuevo en la guía. */
    public function startNewCourier(int $dispatchId): void
    {
        $this->status = $this->problem = null;

        if ($this->managedGuide($dispatchId) !== null) {
            $this->addingCourierFor = $dispatchId;
        }
    }

    public function cancelNewCourier(): void
    {
        $this->reset('addingCourierFor', 'newCourierName', 'newCourierPhone');
    }

    /** Deja la marca de «guía enviada al mensajero» (el WhatsApp se abre en otra pestaña). */
    public function courierSent(int $dispatchId): void
    {
        $this->managedGuide($dispatchId)?->forceFill(['courier_sent_at' => now()])->save();
    }

    /** Guía abierta del proveedor que el encargado puede gestionar; si no, deja el aviso. */
    private function managedGuide(int $dispatchId): ?SupplierDispatch
    {
        $dispatch = SupplierDispatch::query()->where('supplier_id', $this->supplier()->id)->find($dispatchId);

        if ($dispatch === null || ! $this->access()->canAssignCourier()) {
            $this->problem = 'Esa guía no está disponible.';

            return null;
        }

        return $dispatch;
    }

    private function via(): string
    {
        return $this->token !== null ? 'enlace' : 'portal';
    }

    /** «Ya transferí a IComez»: avisa el pago de las guías marcadas (IComez lo confirma). */
    public function reportPayment(SupplierDispatches $dispatches): void
    {
        $this->status = $this->problem = null;
        $supplier = $this->supplier();
        $guides = SupplierDispatch::query()->where('supplier_id', $supplier->id)->whereIn('id', array_map('intval', $this->selected))->get();

        if (! $this->access()->canReportPayment()) {
            $this->problem = 'Tu enlace no registra pagos.';

            return;
        }

        if ($guides->isEmpty()) {
            $this->problem = 'Marca las guías que ya transferiste.';

            return;
        }

        try {
            $count = $this->service($dispatches)->reportPayment($guides, $supplier, $this->portalUser(), $this->paymentNote, $this->token !== null ? 'enlace' : 'portal');
        } catch (OrderRuleException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        $this->selected = [];
        $this->paymentNote = '';
        $this->status = $count === 1 ? 'Pago reportado de 1 guía. IComez lo confirmará.' : "Pago reportado de {$count} guías. IComez lo confirmará.";
        $this->tab = 'paid';
    }

    public function render(): View
    {
        $supplier = $this->supplier();
        $courierId = $this->access() === DispatchAccessRole::Courier ? ($this->resolved()['contactId'] ?? null) : null;
        // El mensajero ve las guías que le asignaron y las que aún no tienen mensajero (D-47).
        $base = fn (): Builder => SupplierDispatch::query()->where('supplier_id', $supplier->id)
            ->when($courierId !== null, fn (Builder $query) => $query->where(fn (Builder $mine) => $mine->where('courier_contact_id', $courierId)->orWhereNull('courier_contact_id')));

        $counts = collect(self::TABS)->only($this->access()->tabs())->map(fn (array $tab, string $key) => $this->scope($base(), $key)->count());
        $awaiting = $base()->where('status', SupplierDispatchStatus::Delivered->value)->whereNull('settled_at')->whereNull('payment_reported_at')->get();

        return view('livewire.supplier.dispatch-guides', [
            'supplier' => $supplier,
            'guides' => $this->scope($base(), $this->tab)->with(['order:id,code,delivery_lat,delivery_lng', 'courier'])->latest('id')->paginate($this->loadedPerPage(self::PER_PAGE)),
            'counts' => $counts,
            'owed' => $awaiting->sum(fn (SupplierDispatch $dispatch) => $dispatch->amountForIcomez()),
            'collected' => (int) $awaiting->sum('amount_to_collect'),
            'signedIn' => $this->portalUser() !== null,
            'access' => $this->access(),
            'courierOptions' => $this->access()->canAssignCourier() ? SupplierDispatches::courierOptions($supplier) : ['supplier' => [], 'icomez' => []],
            'myContactId' => $courierId,
        ]);
    }

    /**
     * @param  Builder<SupplierDispatch>  $query
     * @return Builder<SupplierDispatch>
     */
    private function scope(Builder $query, string $tab): Builder
    {
        $query->whereIn('status', self::TABS[$tab]['statuses']);

        return match ($tab) {
            'to_pay' => $query->whereNull('settled_at')->whereNull('payment_reported_at'),
            // Reportadas por el proveedor (IComez confirmando) y ya confirmadas.
            'paid' => $query->where(fn (Builder $paid) => $paid->whereNotNull('settled_at')->orWhereNotNull('payment_reported_at')),
            default => $query,
        };
    }

    /** Proveedor del enlace (fija la organización) o del usuario del portal. */
    private function supplier(): Supplier
    {
        if ($this->token !== null) {
            $resolved = $this->resolved();
            abort_if($resolved === null, 404);
            $supplier = $resolved['supplier'];
            app(CurrentOrganization::class)->set($supplier->organization);

            return $supplier;
        }

        $user = $this->portalUser();
        abort_if($user === null || $user->supplier_id === null || $user->portal() !== 'supplier', 403);

        return Supplier::query()->findOrFail($user->supplier_id);
    }

    /** Usuario del portal de proveedor (null si entra por enlace). */
    private function portalUser(): ?User
    {
        if ($this->token !== null) {
            return null;
        }

        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
