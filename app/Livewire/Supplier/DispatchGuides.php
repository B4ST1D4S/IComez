<?php

namespace App\Livewire\Supplier;

use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierDispatches;
use App\Enums\SupplierDispatchStatus;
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
    use WithPagination;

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

    public function mount(?string $token = null): void
    {
        $this->token = $token;
        $this->supplier();

        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'open';
        }
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function move(int $dispatchId, string $target, SupplierDispatches $dispatches): void
    {
        $this->status = $this->problem = null;
        $supplier = $this->supplier();
        $state = SupplierDispatchStatus::tryFrom($target);
        $dispatch = SupplierDispatch::query()->where('supplier_id', $supplier->id)->find($dispatchId);

        if ($state === null || $dispatch === null || in_array($state, [SupplierDispatchStatus::Pending, SupplierDispatchStatus::Cancelled], true)) {
            $this->problem = 'Esa guía no está disponible.';

            return;
        }

        try {
            $dispatches->transition($dispatch, $state, $this->portalUser(), $this->notes[$dispatchId] ?? null, $this->token !== null ? 'enlace' : 'portal');
        } catch (OrderRuleException $exception) {
            $this->problem = $exception->getMessage();

            return;
        }

        unset($this->notes[$dispatchId]);
        $this->status = "Guía {$dispatch->code}: «{$state->getLabel()}». IComez ya lo ve.";
    }

    public function render(): View
    {
        $supplier = $this->supplier();
        $base = fn (): Builder => SupplierDispatch::query()->where('supplier_id', $supplier->id);

        $counts = collect(self::TABS)->map(fn (array $tab, string $key) => $this->scope($base(), $key)->count());
        $awaiting = $base()->where('status', SupplierDispatchStatus::Delivered->value)->whereNull('settled_at')->get();

        return view('livewire.supplier.dispatch-guides', [
            'supplier' => $supplier,
            'guides' => $this->scope($base(), $this->tab)->with('order:id,code,delivery_lat,delivery_lng')->latest('id')->paginate(self::PER_PAGE),
            'counts' => $counts,
            'owed' => $awaiting->sum(fn (SupplierDispatch $dispatch) => $dispatch->amountForIcomez()),
            'collected' => (int) $awaiting->sum('amount_to_collect'),
            'signedIn' => $this->portalUser() !== null,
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
            'to_pay' => $query->whereNull('settled_at'),
            'paid' => $query->whereNotNull('settled_at'),
            default => $query,
        };
    }

    /** Proveedor del enlace (fija la organización) o del usuario del portal. */
    private function supplier(): Supplier
    {
        if ($this->token !== null) {
            abort_if(strlen($this->token) !== 64, 404);

            /** @var Supplier $supplier */
            $supplier = Supplier::withoutGlobalScopes()->with('organization')->where('dispatch_token', $this->token)->firstOrFail();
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
