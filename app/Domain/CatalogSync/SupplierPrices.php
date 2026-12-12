<?php

namespace App\Domain\CatalogSync;

use App\Enums\AvailabilityStatus;
use App\Enums\CatalogChangeType;
use App\Models\CatalogChange;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Models\SupplierPriceLink;
use App\Models\User;
use App\Notifications\SupplierPricesSaved;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * El proveedor registra en IComez sus costos (ADR-010), para catálogos que no publican precio.
 *
 * - Entra por un enlace secreto (sin cuenta) o con su usuario del portal de proveedor.
 * - Solo ve y cambia sus propias ofertas: costo, precio sugerido al público, si lo tiene
 *   disponible y cuántas unidades. Nunca ve el precio de venta ni la ganancia de IComez.
 * - Cada cambio queda en el historial de costos («registrado por el proveedor») y como
 *   novedad «Actualizado por el proveedor» para que el equipo revise antes de publicar.
 */
class SupplierPrices
{
    /** Columnas del Excel que descarga y vuelve a subir el proveedor. */
    public const COLUMNS = ['Código', 'Producto', 'Referencia', 'Categoría', 'Costo', 'Precio sugerido al público', 'Disponible', 'Cantidad'];

    public const MAX_AMOUNT = 100_000_000;

    public const MAX_QUANTITY = 1_000_000;

    /**
     * Ofertas activas del proveedor para la hoja (las pendientes de costo primero).
     *
     * @param  ?list<int>  $only  Ofertas elegidas para el enlace (null = todas las del proveedor)
     * @return Builder<SupplierOffer>
     */
    public function query(Supplier $supplier, bool $onlyPending = false, ?string $search = null, ?array $only = null): Builder
    {
        return SupplierOffer::query()
            ->where('supplier_id', $supplier->id)
            ->where('is_active', true)
            ->when($only !== null, fn (Builder $query) => $query->whereKey($only))
            ->when($onlyPending, fn (Builder $query) => $query->where('cost_pending', true))
            ->when(filled($search), function (Builder $query) use ($search): void {
                $term = '%'.Str::lower(trim((string) $search)).'%';
                $query->where(fn (Builder $inner) => $inner
                    ->whereRaw('lower(supplier_product_name) like ?', [$term])
                    ->orWhereRaw('lower(code) like ?', [$term])
                    ->orWhereHas('variant.product', fn (Builder $product) => $product->whereRaw('lower(name) like ?', [$term])->orWhereRaw('lower(reference) like ?', [$term])));
            })
            ->with(['variant.product.images', 'variant.product.category'])
            ->orderByDesc('cost_pending')
            ->orderBy('supplier_product_name')
            ->orderBy('id');
    }

    /** @param  ?list<int>  $only  Ofertas elegidas para el enlace (null = todas) */
    public function pendingCount(Supplier $supplier, ?array $only = null): int
    {
        return SupplierOffer::query()->where('supplier_id', $supplier->id)->where('is_active', true)->where('cost_pending', true)
            ->when($only !== null, fn (Builder $query) => $query->whereKey($only))->count();
    }

    /**
     * Guarda lo que escribió el proveedor. Las filas vacías no cambian nada.
     *
     * @param  array<int|string, array<string, mixed>>  $rows  [id de oferta => [cost, suggested_price, available, quantity]]
     * @return array{saved: int, errors: list<string>}
     */
    public function record(Supplier $supplier, array $rows, ?User $user = null, ?SupplierPriceLink $link = null): array
    {
        $ids = array_map('intval', array_keys($rows));

        // Con un enlace de productos elegidos, solo se cambian esos.
        if ($link?->offer_ids !== null) {
            $ids = array_values(array_intersect($ids, $link->offer_ids));
        }

        $offers = SupplierOffer::query()->where('supplier_id', $supplier->id)
            ->whereKey($ids)
            ->with('variant.product')
            ->get()
            ->keyBy('id');
        $saved = 0;
        $errors = [];

        DB::transaction(function () use ($rows, $offers, $link, &$saved, &$errors): void {
            foreach ($rows as $offerId => $row) {
                $offer = $offers->get((int) $offerId);

                // Una oferta que no es del proveedor se ignora: nunca se toca lo de otro.
                if (! $offer instanceof SupplierOffer) {
                    continue;
                }

                $problem = $this->apply($offer, $row);

                if ($problem !== null) {
                    $errors[] = ($offer->variant->product->name ?? $offer->code).': '.$problem;

                    continue;
                }

                if ($offer->isDirty()) {
                    $oldCost = (int) $offer->getOriginal('cost');
                    $offer->supplier_updated_at = now();
                    $offer->availability_updated_at = $offer->isDirty('availability_status') ? now() : $offer->availability_updated_at;
                    $offer->costChangeSource = 'supplier';
                    $offer->save();
                    $this->note($offer, $oldCost);
                    $saved++;
                }
            }

            if ($link !== null) {
                $link->forceFill(['last_used_at' => now(), 'saved_count' => $link->saved_count + $saved])->save();
            }
        });

        if ($saved > 0) {
            $this->notifyStaff($supplier, $saved);
        }

        return ['saved' => $saved, 'errors' => $errors];
    }

    /**
     * Avisa en la campana del panel a quien maneja los catálogos (puede ver costos) que el
     * proveedor guardó precios, para revisarlos en «Novedades del catálogo».
     */
    private function notifyStaff(Supplier $supplier, int $saved): void
    {
        $staff = User::query()->where('organization_id', $supplier->organization_id)->where('is_active', true)->get()
            ->filter(fn (User $user) => $user->can('catalog_sync.manage'));

        Notification::send($staff, new SupplierPricesSaved($supplier, $saved));
    }

    /**
     * Filas del Excel subido por el proveedor → filas para record(), por código de oferta.
     *
     * @param  list<array<string, string>>  $sheet  Filas de Spreadsheet::read
     * @return array<int, array<string, mixed>>
     */
    public function rowsFromSheet(Supplier $supplier, array $sheet): array
    {
        $codes = array_filter(array_map(fn (array $row) => trim($row['codigo'] ?? ''), $sheet));
        $ids = SupplierOffer::query()->where('supplier_id', $supplier->id)->whereIn('code', $codes)->pluck('id', 'code');
        $rows = [];

        foreach ($sheet as $row) {
            $id = $ids->get(trim($row['codigo'] ?? ''));

            if ($id === null) {
                continue;
            }

            $rows[$id] = [
                'cost' => $row['costo'] ?? '',
                'suggested_price' => $row['precio_sugerido_al_publico'] ?? '',
                'available' => $row['disponible'] ?? '',
                'quantity' => $row['cantidad'] ?? '',
            ];
        }

        return $rows;
    }

    /**
     * Filas para el Excel que descarga el proveedor.
     *
     * @param  ?list<int>  $only  Ofertas elegidas para el enlace (null = todas)
     * @return \Generator<int, list<int|string|null>>
     */
    public function sheetRows(Supplier $supplier, ?array $only = null): \Generator
    {
        foreach ($this->query($supplier, only: $only)->lazy(200) as $offer) {
            yield [
                $offer->code,
                $offer->variant->product->name ?? $offer->supplier_product_name,
                $offer->variant->product->reference ?? '',
                $offer->variant->product->category->name ?? '',
                $offer->cost_pending ? null : $offer->cost,
                $offer->reference_price,
                $offer->supplier_available === false ? 'No' : 'Sí',
                $offer->reported_quantity,
            ];
        }
    }

    /**
     * @param  ?list<int>  $offerIds  Productos elegidos (ofertas del proveedor); null = todos los suyos
     */
    public function createLink(Supplier $supplier, User $user, ?array $offerIds = null): SupplierPriceLink
    {
        if (! $user->can('offers.manage')) {
            throw new CatalogSyncException('No tienes permiso para pedir costos al proveedor.');
        }

        if ($offerIds !== null) {
            $offerIds = SupplierOffer::query()->where('supplier_id', $supplier->id)->where('is_active', true)
                ->whereKey($offerIds)->orderBy('id')->pluck('id')->all();

            if ($offerIds === []) {
                throw new CatalogSyncException('Ninguno de los productos elegidos es de '.$supplier->name.'.');
            }
        }

        return SupplierPriceLink::query()->create(['supplier_id' => $supplier->id, 'offer_ids' => $offerIds, 'created_by' => $user->id]);
    }

    public function message(SupplierPriceLink $link): string
    {
        $pending = $this->pendingCount($link->supplier, $link->offer_ids);

        return "Hola {$link->supplier->name}, te escribe IComez. Para vender tus productos necesitamos tus precios"
            .($pending > 0 ? " ({$pending} productos pendientes)" : '').".\n\n"
            ."Regístralos aquí, como en una hoja de Excel (no necesitas cuenta):\n{$link->publicUrl()}\n\n"
            .'Por cada producto: tu costo, el precio sugerido al público, si lo tienes disponible y cuántas unidades. '
            .'El enlace vence el '.$link->expires_at->timezone('America/Bogota')->format('d/m/Y').'. ¡Gracias!';
    }

    /** Enlace wa.me al WhatsApp del contacto principal del proveedor, o para elegir contacto. */
    public function whatsappLink(SupplierPriceLink $link): string
    {
        $contact = $link->supplier->primaryContact ?? $link->supplier->contacts()->first();
        $digits = preg_replace('/\D+/', '', (string) ($contact?->whatsapp ?: $contact?->phone)) ?? '';
        $number = strlen($digits) === 10 ? '57'.$digits : $digits;

        return WhatsApp::link($number !== '' ? $number : null, $this->message($link)) ?? WhatsApp::share($this->message($link));
    }

    /** Correo del contacto principal (o el primero que tenga), si hay. */
    public function contactEmail(Supplier $supplier): ?string
    {
        $contact = $supplier->primaryContact;
        $email = filled($contact?->email) ? $contact->email : $supplier->contacts()->whereNotNull('email')->value('email');

        return filled($email) ? (string) $email : null;
    }

    /**
     * Aplica una fila a la oferta (sin guardar). Devuelve el problema, o null si está bien.
     *
     * @param  array<string, mixed>  $row
     */
    private function apply(SupplierOffer $offer, array $row): ?string
    {
        $cost = $this->amount($row['cost'] ?? null);
        $suggested = $this->amount($row['suggested_price'] ?? null);
        $quantity = $this->amount($row['quantity'] ?? null);

        if ($cost === false || $suggested === false || $quantity === false) {
            return 'escribe solo números (sin letras).';
        }

        if ($cost !== null) {
            if ($cost < 1 || $cost > self::MAX_AMOUNT) {
                return 'el costo debe ser mayor que 0.';
            }

            $offer->cost = $cost;
            $offer->cost_pending = false;
        }

        if ($suggested !== null && ($suggested > self::MAX_AMOUNT || $suggested < 1)) {
            return 'revisa el precio sugerido.';
        }

        if ($suggested !== null && $suggested < ($cost ?? ($offer->cost_pending ? 0 : $offer->cost))) {
            return 'el precio sugerido al público no puede ser menor que tu costo.';
        }

        if ($quantity !== null && $quantity > self::MAX_QUANTITY) {
            return 'revisa la cantidad.';
        }

        $offer->reference_price = $suggested;
        $offer->reported_quantity = $quantity;

        // Solo cuenta como respuesta del proveedor si cambió lo que se veía (casilla marcada = disponible).
        if (array_key_exists('available', $row) && $row['available'] !== '' && $row['available'] !== null
            && $this->yes($row['available']) !== ($offer->supplier_available !== false)) {
            $offer->supplier_available = $this->yes($row['available']);
        }

        if ($offer->isDirty(['supplier_available', 'reported_quantity'])) {
            $available = $offer->supplier_available !== false && ($quantity === null || $quantity > 0);
            $offer->availability_status = $available ? AvailabilityStatus::ReportedAvailable : AvailabilityStatus::OutOfStock;
        }

        return null;
    }

    /** Pesos o cantidad: null si está vacío, false si no es un número. */
    private function amount(mixed $value): int|false|null
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        // «12.000», «$12.000» o «12000» → 12000 (pesos enteros, sin centavos).
        $text = preg_replace('/[\s$]/u', '', $text) ?? '';

        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $text) === 1) {
            $text = str_replace('.', '', $text);
        }

        return preg_match('/^\d+$/', $text) === 1 ? (int) $text : false;
    }

    private function yes(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(Str::lower(Str::ascii(trim((string) $value))), ['si', 's', '1', 'true', 'yes', 'x'], true);
    }

    private function note(SupplierOffer $offer, int $oldCost): void
    {
        if ($offer->catalog_source_id === null) {
            return;
        }

        CatalogChange::query()->create([
            'catalog_source_id' => $offer->catalog_source_id,
            'supplier_offer_id' => $offer->id,
            'product_id' => $offer->variant->product_id,
            'type' => CatalogChangeType::SupplierUpdate,
            'external_id' => Str::limit((string) ($offer->supplier_reference ?? $offer->code), 80, ''),
            'external_name' => Str::limit((string) ($offer->supplier_product_name ?? $offer->variant->product->name ?? $offer->code), 250, ''),
            'old_cost' => $oldCost > 0 && $oldCost !== $offer->cost ? $oldCost : null,
            'new_cost' => $offer->cost,
        ]);
    }
}
