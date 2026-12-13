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

    /** Largo máximo de la referencia que escribe el proveedor. */
    public const MAX_REFERENCE = 60;

    public const MAX_AMOUNT = 100_000_000;

    public const MAX_QUANTITY = 1_000_000;

    /**
     * Ofertas activas del proveedor para la hoja (las pendientes de costo primero).
     *
     * @param  ?list<int>  $only  Ofertas elegidas para el enlace (null = todas las del proveedor)
     * @param  array<int, int>  $priorities  Oferta => prioridad del enlace (vacío = sin prioridades)
     * @return Builder<SupplierOffer>
     */
    public function query(Supplier $supplier, bool $onlyPending = false, ?string $search = null, ?array $only = null, array $priorities = []): Builder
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
            // Con varias solicitudes en el mismo enlace: Prioridad 1 primero, luego 2, 3…
            ->when($priorities !== [], fn (Builder $query) => $query->orderByRaw(
                'case '.implode(' ', array_map(fn (int $id, int $priority) => "when id = {$id} then {$priority}", array_keys($priorities), $priorities)).' else '.(max($priorities) + 1).' end'
            ))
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

                // Referencia que escribió el proveedor (solo si el producto no tenía).
                $product = $offer->variant->product ?? null;
                $referenceAdded = $product !== null && $product->isDirty('reference');

                if ($referenceAdded) {
                    $product->save();
                }

                if ($offer->isDirty()) {
                    $oldCost = (int) $offer->getOriginal('cost');
                    $offer->supplier_updated_at = now();
                    $offer->availability_updated_at = $offer->isDirty('availability_status') ? now() : $offer->availability_updated_at;
                    $offer->costChangeSource = 'supplier';
                    $offer->save();
                    $this->note($offer, $oldCost);
                    $saved++;
                } elseif ($referenceAdded) {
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
                'reference' => $row['referencia'] ?? '',
            ];
        }

        return $rows;
    }

    /**
     * Encabezados del Excel: con prioridades, la primera columna dice la prioridad de cada fila.
     *
     * @param  array<int, int>  $priorities
     * @return list<string>
     */
    public static function columns(array $priorities = []): array
    {
        return $priorities !== [] ? ['Prioridad', ...self::COLUMNS] : self::COLUMNS;
    }

    /**
     * Filas para el Excel que descarga el proveedor.
     *
     * @param  ?list<int>  $only  Ofertas elegidas para el enlace (null = todas)
     * @param  array<int, int>  $priorities  Oferta => prioridad del enlace (vacío = sin prioridades)
     * @return \Generator<int, list<int|string|null>>
     */
    public function sheetRows(Supplier $supplier, ?array $only = null, array $priorities = [], bool $onlyPending = false, ?string $search = null): \Generator
    {
        // Mismo orden y filtro que la hoja en pantalla (prioridades, «Sin precio», búsqueda).
        foreach ($this->query($supplier, $onlyPending, $search, $only, $priorities)->lazy(200) as $offer) {
            $priority = $priorities !== [] ? ['Prioridad '.($priorities[$offer->id] ?? max($priorities) + 1)] : [];

            yield [
                ...$priority,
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
        return $this->requestPrices($supplier, $user, $offerIds)['link'];
    }

    /**
     * Pide costos al proveedor (D-34). Si ya tiene un enlace vigente, no crea otro: suma los
     * productos nuevos al mismo enlace como la siguiente prioridad (Prioridad 2, 3…) y
     * conserva la fecha de vencimiento. Solo crea un enlace nuevo cuando el anterior venció.
     *
     * @param  ?list<int>  $offerIds  Productos elegidos (ofertas del proveedor); null = todos los suyos
     * @return array{link: SupplierPriceLink, reused: bool, added: int, priority: ?int}
     */
    public function requestPrices(Supplier $supplier, User $user, ?array $offerIds = null): array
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

        return DB::transaction(function () use ($supplier, $user, $offerIds): array {
            $active = SupplierPriceLink::query()->where('supplier_id', $supplier->id)
                ->where('expires_at', '>', now())->latest('id')->lockForUpdate()->first();

            if ($active === null) {
                $link = SupplierPriceLink::query()->create([
                    'supplier_id' => $supplier->id, 'offer_ids' => $offerIds,
                    'offer_groups' => $offerIds !== null ? [$offerIds] : null, 'created_by' => $user->id,
                ]);

                return ['link' => $link, 'reused' => false, 'added' => $offerIds !== null ? count($offerIds) : 0, 'priority' => null];
            }

            // El enlace vigente ya es de todos los productos: no hay nada que sumar.
            if ($active->offer_ids === null) {
                return ['link' => $active, 'reused' => true, 'added' => 0, 'priority' => null];
            }

            $groups = $active->offer_groups ?? [$active->offer_ids];

            // Ahora se piden todos: el enlace pasa a mostrar todo, con las prioridades primero.
            if ($offerIds === null) {
                $active->forceFill(['offer_ids' => null, 'offer_groups' => $groups])->save();

                return ['link' => $active, 'reused' => true, 'added' => 0, 'priority' => null];
            }

            $new = array_values(array_diff($offerIds, $active->offer_ids));

            if ($new === []) {
                return ['link' => $active, 'reused' => true, 'added' => 0, 'priority' => null];
            }

            $groups[] = $new;
            $active->forceFill(['offer_ids' => array_merge($active->offer_ids, $new), 'offer_groups' => $groups])->save();

            return ['link' => $active, 'reused' => true, 'added' => count($new), 'priority' => count($groups)];
        });
    }

    public function message(SupplierPriceLink $link, ?int $priority = null, int $added = 0): string
    {
        $pending = $this->pendingCount($link->supplier, $link->offer_ids);

        // Solicitud sumada al enlace vigente: mismo enlace, se avisa qué hay de nuevo.
        if ($priority !== null && $added > 0) {
            return "Hola {$link->supplier->name}, te escribe IComez. Te agregamos {$added} productos más en el mismo enlace, "
                ."en la sección «Prioridad {$priority}».\n\n"
                ."Regístralos aquí:\n{$link->publicUrl()}\n\n"
                .'Si puedes, empieza por «Prioridad 1». El enlace vence el '.$link->expires_at->timezone('America/Bogota')->format('d/m/Y').'. ¡Gracias!';
        }

        return "Hola {$link->supplier->name}, te escribe IComez. Para vender tus productos necesitamos tus precios"
            .($pending > 0 ? " ({$pending} productos pendientes)" : '').".\n\n"
            ."Regístralos aquí, como en una hoja de Excel (no necesitas cuenta):\n{$link->publicUrl()}\n\n"
            .'Por cada producto: tu costo, el precio sugerido al público, si lo tienes disponible y cuántas unidades. '
            .'El enlace vence el '.$link->expires_at->timezone('America/Bogota')->format('d/m/Y').'. ¡Gracias!';
    }

    /** Enlace wa.me al WhatsApp del contacto principal del proveedor, o para elegir contacto. */
    public function whatsappLink(SupplierPriceLink $link, ?int $priority = null, int $added = 0): string
    {
        $contact = $link->supplier->primaryContact ?? $link->supplier->contacts()->first();
        $digits = preg_replace('/\D+/', '', (string) ($contact?->whatsapp ?: $contact?->phone)) ?? '';
        $number = strlen($digits) === 10 ? '57'.$digits : $digits;

        $message = $this->message($link, $priority, $added);

        return WhatsApp::link($number !== '' ? $number : null, $message) ?? WhatsApp::share($message);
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

        // El proveedor puede escribir la referencia de un producto que no la tiene (D-34).
        $reference = trim((string) ($row['reference'] ?? ''));
        $product = $offer->variant->product ?? null;

        if ($reference !== '' && $product !== null && blank($product->reference)) {
            if (mb_strlen($reference) > self::MAX_REFERENCE) {
                return 'la referencia es muy larga (máximo '.self::MAX_REFERENCE.' caracteres).';
            }

            $product->reference = $reference;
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
