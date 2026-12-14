<?php

namespace App\Livewire\Supplier;

use App\Domain\CatalogSync\SupplierPrices;
use App\Livewire\Concerns\LoadsMoreOnScroll;
use App\Models\Supplier;
use App\Models\SupplierPriceLink;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Spreadsheet;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Hoja de precios del proveedor (ADR-010): sus productos en filas, con casillas para costo,
 * precio sugerido al público, disponible y cantidad, como en Excel. Entra con el enlace
 * secreto (sin cuenta) o con su usuario del portal de proveedor. Solo ve lo suyo y nunca
 * el precio de venta ni la ganancia de IComez.
 */
#[Layout('layouts::supplier')]
#[Title('Mis precios')]
class PriceSheet extends Component
{
    use LoadsMoreOnScroll, WithPagination;
    use WithFileUploads;

    public const PER_PAGE = 30;

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public int $supplierId = 0;

    public bool $onlyPending = true;

    public string $search = '';

    /** @var array<int|string, array{cost: string, suggested_price: string, available: bool, quantity: string}> */
    public array $rows = [];

    /** @var ?TemporaryUploadedFile */
    public $sheetFile = null;

    public ?string $status = null;

    /** @var list<string> */
    public array $problems = [];

    public function mount(?string $token = null): void
    {
        $this->token = $token;
        $supplier = $this->supplier();
        $this->supplierId = $supplier->id;
        // Siempre abre en «Sin precio»: lo que falta primero. «Todos» queda a un toque.
        $this->onlyPending = true;
    }

    public function updatedOnlyPending(): void
    {
        $this->resetPage();
        $this->resetLoadedChunks();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->resetLoadedChunks();
    }

    public function save(SupplierPrices $prices): void
    {
        $link = $this->link();
        abort_if($link?->isExpired() ?? false, 403);

        $result = $prices->record($this->supplier(), $this->rows, $this->portalUser(), $link);
        $this->problems = $result['errors'];
        $this->status = $result['saved'] > 0
            ? 'Guardamos '.trans_choice('1 producto|:count productos', $result['saved']).'. ¡Gracias! El equipo de IComez ya puede verlos.'
            : ($result['errors'] === [] ? 'No había cambios por guardar.' : null);
    }

    public function download(SupplierPrices $prices): StreamedResponse
    {
        $supplier = $this->supplier();

        $priorities = $this->link()?->priorities() ?? [];

        // Igual que en pantalla: mismo orden (prioridades) y mismo filtro («Sin precio»/«Todos», búsqueda).
        return Spreadsheet::download('precios-'.str($supplier->name)->slug(), SupplierPrices::columns($priorities),
            $prices->sheetRows($supplier, $this->link()?->offer_ids, $priorities, $this->onlyPending, $this->search));
    }

    public function updatedSheetFile(SupplierPrices $prices): void
    {
        $this->validate(['sheetFile' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt']], [
            'sheetFile.mimes' => 'Sube el archivo en Excel (.xlsx) o CSV.',
            'sheetFile.max' => 'El archivo no puede pesar más de 5 MB.',
        ]);

        $link = $this->link();
        abort_if($link?->isExpired() ?? false, 403);

        try {
            $sheet = Spreadsheet::read($this->sheetFile->getRealPath(), $this->sheetFile->getClientOriginalExtension());
        } catch (\Throwable) {
            $this->problems = ['No se pudo leer el archivo. Usa el Excel que descargas aquí.'];

            return;
        } finally {
            $this->sheetFile = null;
        }

        $supplier = $this->supplier();
        $result = $prices->record($supplier, $prices->rowsFromSheet($supplier, $sheet), $this->portalUser(), $link);
        $this->problems = $result['errors'];
        $this->status = 'Del archivo guardamos '.trans_choice('1 producto|:count productos', $result['saved']).'.';
        $this->rows = [];
    }

    public function render(SupplierPrices $prices): View
    {
        $link = $this->link();
        $supplier = $this->supplier();
        $expired = $link?->isExpired() ?? false;

        $priorities = $link?->priorities() ?? [];
        $offers = $expired ? null : $prices->query($supplier, $this->onlyPending, $this->search, $link?->offer_ids, $priorities)->paginate($this->loadedPerPage(self::PER_PAGE));

        foreach ($offers?->items() ?? [] as $offer) {
            $this->rows[$offer->id] ??= [
                'cost' => $offer->cost_pending ? '' : (string) $offer->cost,
                'suggested_price' => $offer->reference_price !== null ? (string) $offer->reference_price : '',
                'available' => $offer->supplier_available !== false,
                'quantity' => $offer->reported_quantity !== null ? (string) $offer->reported_quantity : '',
                'reference' => '',
            ];
        }

        return view('livewire.supplier.price-sheet', [
            'supplier' => $supplier,
            'offers' => $offers,
            'expired' => $expired,
            'link' => $link,
            'priorities' => $priorities,
            'pending' => $prices->pendingCount($supplier, $link?->offer_ids),
            'signedIn' => $this->portalUser() !== null,
        ]);
    }

    /** Enlace secreto en uso (fija la organización de la petición), o null si entra con usuario. */
    private function link(): ?SupplierPriceLink
    {
        if ($this->token === null) {
            return null;
        }

        abort_if(strlen($this->token) !== 64, 404);

        /** @var SupplierPriceLink $link */
        $link = SupplierPriceLink::withoutGlobalScopes()->with(['organization', 'supplier' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('token', $this->token)->firstOrFail();
        app(CurrentOrganization::class)->set($link->organization);

        return $link;
    }

    private function supplier(): Supplier
    {
        $link = $this->link();

        if ($link !== null) {
            return $link->supplier;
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
