<?php

namespace App\Domain\CatalogSync;

use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use App\Models\CatalogSourceItem;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Lee un catálogo público de Treinta (catalogo.treinta.co/{tienda}) autorizado por el proveedor
 * (ADR-006 y ADR-010) usando solo sus páginas públicas, las mismas que ve cualquier visitante.
 *
 * Cada página pública muestra hasta 12 productos, así que se recorre por categorías, por los
 * órdenes que ofrece la tienda (nombre, precio, fecha) y por búsquedas con palabras de los
 * nombres, hasta que dejan de aparecer productos nuevos. Luego se abre la ficha de cada uno:
 * trae las variantes «Mayorista» (costo de IComez, nunca visible al cliente) y «Detal»
 * (referencia interna), el stock, el stock mínimo y todas las fotos.
 *
 * Como no hay forma pública de saber el total, la lectura se trata como parcial: lo que no
 * aparece no se marca agotado; un producto queda agotado cuando el proveedor publica stock 0.
 */
class TreintaClient
{
    public const HOST = 'catalogo.treinta.co';

    public const IMAGE_HOST = 'cdn.treinta.co';

    private const SORTS = ['price-asc', 'price-desc', 'created-at-desc', 'created-at-asc'];

    private const USER_AGENT = 'Mozilla/5.0 (compatible; IComez catálogo autorizado)';

    /** Búsquedas máximas y cuántas seguidas sin novedad detienen la búsqueda. */
    private const MAX_SEARCHES = 120;

    private const STOP_AFTER_EMPTY_SEARCHES = 15;

    /** @var array<string, array{category: ?string, summary: array<string, mixed>}> */
    private array $found = [];

    /** Avisos de la última lectura (fichas que no se pudieron abrir, etc.). */
    public array $warnings = [];

    /** La última lectura abrió todas las fichas (si no, solo las nuevas o con cambios). */
    public bool $fullRead = true;

    /** Productos sin cambios en la última lectura (no se abrió su ficha). */
    public int $skipped = 0;

    /**
     * Recibe el avance de la lectura para mostrarlo en pantalla (ver SyncProgress).
     *
     * @var (Closure(array{phase: string, done: int, total: int, found: int}): void)|null
     */
    public ?Closure $onProgress = null;

    /** «newbarber» desde https://catalogo.treinta.co/newbarber. */
    public static function storeSlug(string $url): string
    {
        $parts = parse_url($url);
        $slug = explode('/', trim((string) ($parts['path'] ?? ''), '/'))[0];

        if (($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== self::HOST || ! preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
            throw new CatalogSyncException('El enlace debe ser del tipo https://catalogo.treinta.co/nombre-de-la-tienda.');
        }

        return $slug;
    }

    /**
     * Lee el catálogo. Lectura rápida: los productos ya conocidos cuya huella de la lista no
     * cambió (precios, existencia, visible, nombre, foto) no se vuelven a abrir; se usan los datos
     * guardados. Cada «full_read_hours» se abren todas las fichas ($this->fullRead).
     *
     * @return list<ExternalProduct>
     */
    public function fetch(CatalogSource $source): array
    {
        $slug = self::storeSlug($source->url);
        $this->found = [];
        $this->warnings = [];
        $this->skipped = 0;
        $hours = max(1, (int) config('icomez.treinta.full_read_hours', 24));
        $this->fullRead = $source->last_full_read_at === null || $source->last_full_read_at->lt(now()->subHours($hours));

        /** @var Collection<string, CatalogSourceItem> $known */
        $known = $source->exists && ! $this->fullRead
            ? CatalogSourceItem::query()->where('catalog_source_id', $source->id)->whereNotNull('fingerprint')->get()->keyBy('external_id')
            : new Collection;

        $home = $this->text($this->page($slug));
        $categories = $this->categories($home);
        [$products, $hasMore] = $this->listing($home);
        $this->collect($products, null);

        if ($hasMore) {
            $this->sweep($slug, [['params' => [], 'category' => null]]);
        }

        // Etapa 1: buscar productos (categorías de a varias y, al final, búsquedas por palabras).
        $steps = count($categories) + 1;
        $batch = max(1, (int) config('icomez.treinta.concurrency', 4));

        foreach (array_chunk($categories, $batch) as $index => $group) {
            $this->report(SyncProgress::LISTING, $index * $batch, $steps);
            $this->sweep($slug, array_map(fn (string $category) => ['params' => ['category' => $category], 'category' => $category], $group));
        }

        $this->report(SyncProgress::LISTING, $steps - 1, $steps);
        $this->searchUntilSaturated($slug);

        if ($this->found === []) {
            throw new CatalogSyncException('No se encontraron productos en el catálogo de Treinta. Revisa el enlace.');
        }

        // Etapa 2: abrir solo las fichas nuevas o con cambios (todas en la lectura completa).
        $result = [];
        $toRead = [];

        foreach ($this->found as $id => $entry) {
            $fingerprint = self::fingerprint($entry['summary']);
            $stored = $known->get($id);

            if ($stored !== null && $stored->fingerprint === $fingerprint) {
                $result[] = $this->fromStored($stored, $entry['category'], $fingerprint);
                $this->skipped++;

                continue;
            }

            $toRead[$id] = $entry;
        }

        $done = 0;
        $total = count($toRead);

        foreach (array_chunk($toRead, $batch, true) as $chunk) {
            $this->report(SyncProgress::DETAILS, $done, $total);
            $pages = $this->pages($slug, array_map(fn ($entry) => ['params' => [], 'path' => 'product/'], $chunk), productPaths: true);

            foreach ($chunk as $id => $entry) {
                $id = (string) $id;
                $html = $pages[$id] ?? null;
                $detail = $html !== null ? $this->productDetail($this->text($html), $id) : null;

                if ($html === null) {
                    $this->warnings[] = 'No se pudo abrir la ficha de «'.trim((string) ($entry['summary']['name'] ?? $id)).'»; se usó el resumen de la lista.';
                }

                $result[] = $this->toExternal($id, $entry['category'], $entry['summary'], $detail, self::fingerprint($entry['summary']));
                $done++;
            }
        }

        return $result;
    }

    /**
     * Consulta en vivo un solo producto (al entrar un pedido): 1 página, sin pausa y con poco
     * tiempo de espera. Null si no se pudo leer (se usa lo guardado de la última sincronización).
     */
    public function liveProduct(CatalogSource $source, string $externalId): ?ExternalProduct
    {
        try {
            $response = Http::timeout(6)->withUserAgent(self::USER_AGENT)
                ->get('https://'.self::HOST.'/'.self::storeSlug($source->url).'/product/'.rawurlencode($externalId));

            if (! $response->successful()) {
                return null;
            }

            $detail = $this->productDetail($this->text($response->body()), $externalId);
        } catch (Throwable) {
            return null;
        }

        return is_array($detail) ? $this->toExternal($externalId, null, $detail, $detail, self::fingerprint($detail)) : null;
    }

    /**
     * Huella de lo que muestra la lista: precios (más bajo y más alto de sus variantes),
     * existencia total, visible, nombre y foto. Si no cambia, la ficha tampoco.
     *
     * @param  array<string, mixed>  $summary
     */
    public static function fingerprint(array $summary): string
    {
        return sha1((string) json_encode([
            array_map(fn ($value) => self::money($value), (array) ($summary['price'] ?? [])),
            $summary['stock'] ?? null,
            (int) ($summary['isVisible'] ?? 1),
            trim((string) ($summary['name'] ?? '')),
            $summary['imageUrl'] ?? null,
        ]));
    }

    /** Producto sin cambios: los datos guardados en la última lectura de su ficha. */
    private function fromStored(CatalogSourceItem $item, ?string $category, string $fingerprint): ExternalProduct
    {
        return new ExternalProduct(
            externalId: $item->external_id,
            name: $item->name,
            category: $category !== null ? trim($category) : $item->external_category,
            unitCost: $item->unit_cost,
            packInfo: $item->pack_info,
            imageUrls: $item->image_urls ?? [],
            isVisible: $item->is_visible,
            reportedQuantity: $item->reported_quantity,
            referencePrice: $item->reference_price,
            description: $item->description,
            fingerprint: $fingerprint,
        );
    }

    private function report(string $phase, int $done, int $total): void
    {
        if ($this->onProgress !== null) {
            ($this->onProgress)(['phase' => $phase, 'done' => $done, 'total' => $total, 'found' => count($this->found)]);
        }
    }

    /**
     * Listas (categorías o todo) leídas a la vez y, las que tienen más de 12, en sus otros órdenes.
     *
     * @param  list<array{params: array<string, string>, category: ?string}>  $lists
     */
    private function sweep(string $slug, array $lists): void
    {
        $first = $this->pages($slug, array_map(fn (array $list) => ['params' => $list['params'], 'path' => ''], $lists));
        $sorted = [];

        foreach ($lists as $index => $list) {
            if (($first[$index] ?? null) === null) {
                continue;
            }

            [$products, $hasMore] = $this->listing($this->text($first[$index]));
            $this->collect($products, $list['category']);

            if ($hasMore) {
                foreach (self::SORTS as $sort) {
                    $sorted[] = ['params' => [...$list['params'], 'sort' => $sort], 'path' => '', 'category' => $list['category']];
                }
            }
        }

        foreach ($this->pages($slug, $sorted) as $index => $html) {
            if ($html !== null) {
                [$products] = $this->listing($this->text($html));
                $this->collect($products, $sorted[$index]['category']);
            }
        }
    }

    /** Busca con las palabras más frecuentes de los nombres (varias a la vez) hasta que no aparezcan productos nuevos. */
    private function searchUntilSaturated(string $slug): void
    {
        $searched = [];
        $empty = 0;
        $batch = max(1, (int) config('icomez.treinta.concurrency', 4));

        while (count($searched) < self::MAX_SEARCHES && $empty < self::STOP_AFTER_EMPTY_SEARCHES) {
            $words = [];

            while (count($words) < $batch && ($word = $this->nextSearchWord($searched)) !== null) {
                $searched[$word] = true;
                $words[] = $word;
            }

            if ($words === []) {
                break;
            }

            $before = count($this->found);
            $this->sweep($slug, array_map(fn (string $word) => ['params' => ['query' => $word], 'category' => null], $words));
            $empty = count($this->found) > $before ? 0 : $empty + count($words);
        }
    }

    /** @param array<string, true> $searched */
    private function nextSearchWord(array $searched): ?string
    {
        $counts = [];

        foreach ($this->found as $entry) {
            preg_match_all('/[\p{L}]{4,}/u', Str::lower((string) ($entry['summary']['name'] ?? '')), $matches);

            foreach (array_unique($matches[0]) as $word) {
                $counts[$word] = ($counts[$word] ?? 0) + 1;
            }
        }

        arsort($counts);

        foreach (array_keys($counts) as $word) {
            if (! isset($searched[$word])) {
                return (string) $word;
            }
        }

        return null;
    }

    /** @param list<array<string, mixed>> $products */
    private function collect(array $products, ?string $category): void
    {
        foreach ($products as $product) {
            $id = (string) ($product['id'] ?? '');

            if ($id === '') {
                continue;
            }

            $current = $this->found[$id] ?? null;
            $this->found[$id] = [
                'category' => $current['category'] ?? $category,
                'summary' => $product,
            ];
        }
    }

    /**
     * Convierte la ficha del producto (o, si no se pudo leer, el resumen de la lista) al formato común.
     *
     * @param  array<string, mixed>  $summary
     * @param  ?array<string, mixed>  $detail
     */
    private function toExternal(string $id, ?string $category, array $summary, ?array $detail, ?string $fingerprint = null): ExternalProduct
    {
        $product = is_array($detail) && ($detail['id'] ?? null) === $id ? $detail : $summary;
        $variants = is_array($product['variants'] ?? null) ? $product['variants'] : [];
        $wholesale = $this->variant($variants, 'mayor');
        $retail = $this->variant($variants, 'detal');
        $prices = array_map(fn ($value) => self::money($value), (array) ($summary['price'] ?? []));

        $cost = $wholesale !== null
            ? self::money($wholesale['price'] ?? 0)
            : ($variants !== [] ? min(array_map(fn (array $v) => self::money($v['price'] ?? 0), $variants)) : ($prices !== [] ? min($prices) : 0));
        $quantity = $wholesale['stock'] ?? $product['stock'] ?? $summary['stock'] ?? null;
        $retailPrice = $retail !== null ? self::money($retail['price'] ?? 0) : null;
        $minimum = $wholesale['stockMin'] ?? null;
        $isVisible = (int) ($product['isVisible'] ?? 1) === 1 && ($wholesale === null || ($wholesale['status'] ?? 'enabled') === 'enabled');

        $detailCategory = is_string($product['category'] ?? null) && ! str_starts_with((string) $product['category'], '$') ? trim((string) $product['category']) : null;
        $images = is_array($product['imageUrls'] ?? null) ? $product['imageUrls'] : [($product['imageUrl'] ?? null)];

        return new ExternalProduct(
            externalId: $id,
            name: trim(preg_replace('/\s+/', ' ', (string) ($product['name'] ?? $summary['name'] ?? '')) ?? ''),
            category: $category !== null ? trim($category) : ($detailCategory ?? CatalogSourceCategory::UNCATEGORIZED),
            unitCost: $cost,
            packInfo: collect([
                $retailPrice ? 'Precio detal del proveedor: $'.number_format($retailPrice, 0, ',', '.') : null,
                $minimum !== null ? 'stock mínimo '.(int) $minimum : null,
            ])->filter()->implode(' · ') ?: null,
            imageUrls: array_values(array_filter($images, fn ($url) => is_string($url) && self::isImageAllowed($url))),
            isVisible: $isVisible,
            reportedQuantity: is_numeric($quantity) ? max(0, (int) $quantity) : null,
            referencePrice: $retailPrice,
            description: is_string($product['description'] ?? null) ? trim((string) $product['description']) : null,
            fingerprint: $fingerprint,
        );
    }

    /**
     * La variante cuyo nombre o «Tipo de venta» contiene la palabra (mayor / detal).
     *
     * @param  list<array<string, mixed>>  $variants
     * @return array<string, mixed>|null
     */
    private function variant(array $variants, string $word): ?array
    {
        foreach ($variants as $variant) {
            $labels = [(string) ($variant['name'] ?? ''), ...array_map(fn ($attribute) => (string) ($attribute['value'] ?? ''), (array) ($variant['attributes'] ?? []))];

            if (Str::contains(Str::lower(Str::ascii(implode(' ', $labels))), $word)) {
                return $variant;
            }
        }

        return null;
    }

    public static function isImageAllowed(string $url): bool
    {
        return str_starts_with($url, 'https://') && parse_url($url, PHP_URL_HOST) === self::IMAGE_HOST;
    }

    /** «55000.00» → 55000 pesos (sin decimales, ADR-005). */
    public static function money(mixed $value): int
    {
        return preg_match('/^\s*(\d+)/', (string) $value, $match) === 1 ? (int) $match[1] : 0;
    }

    /**
     * Productos de una página de lista y si hay más de los que muestra.
     *
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    public function listing(string $text): array
    {
        $products = $this->array($text, '"initialProducts":[');
        $hasMore = preg_match('/"hasNextPage":(true|false)/', $text, $match) === 1 && $match[1] === 'true';

        return [is_array($products) ? array_values(array_filter($products, 'is_array')) : [], $hasMore];
    }

    /** @return list<string> */
    public function categories(string $text): array
    {
        $categories = $this->array($text, '"categories":[');

        return is_array($categories)
            ? array_values(array_filter(array_map(fn ($category) => is_array($category) ? trim((string) ($category['name'] ?? '')) : '', $categories)))
            : [];
    }

    /** Texto de datos que Next.js incrusta en la página (self.__next_f.push). */
    public function text(string $html): string
    {
        preg_match_all('/self\.__next_f\.push\(\[1,"(.*?)"\]\)/s', $html, $matches);

        return implode('', array_map(fn (string $chunk) => (string) json_decode('"'.$chunk.'"'), $matches[1]));
    }

    /** @return array<mixed>|null */
    private function array(string $text, string $marker): ?array
    {
        $start = strpos($text, $marker);

        return $start === false ? null : $this->decodeAt($text, $start + strlen($marker) - 1);
    }

    /**
     * El producto de la ficha. Se busca por su id exacto: la página trae también un bloque de
     * textos de la interfaz llamado «product» que no es el producto.
     *
     * @return array<mixed>|null
     */
    public function productDetail(string $text, string $id): ?array
    {
        $marker = '"product":{"id":'.json_encode($id);
        $position = strpos($text, $marker);

        return $position === false ? null : $this->decodeAt($text, $position + strlen('"product":'));
    }

    /** Decodifica el JSON que empieza en $start ([ o {) hasta su cierre. */
    private function decodeAt(string $text, int $start): ?array
    {
        $depth = 0;
        $inString = false;
        $length = strlen($text);

        for ($i = $start; $i < $length; $i++) {
            $char = $text[$i];

            if ($inString) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '[' || $char === '{') {
                $depth++;
            } elseif ($char === ']' || $char === '}') {
                $depth--;

                if ($depth === 0) {
                    $decoded = json_decode(substr($text, $start, $i - $start + 1), true);

                    return is_array($decoded) ? $decoded : null;
                }
            }
        }

        return null;
    }

    /** @param array<string, string> $params */
    private function page(string $slug, array $params = [], string $path = ''): string
    {
        // Pausa entre páginas para no cargar el sitio del proveedor (config icomez.treinta.pause_ms).
        usleep(max(0, (int) config('icomez.treinta.pause_ms', 250)) * 1000);

        $response = Http::timeout(30)->retry(2, 1000, throw: false)
            ->withUserAgent(self::USER_AGENT)
            ->get($this->url($slug, $path), $params);

        if (! $response->successful()) {
            throw new CatalogSyncException('El catálogo de Treinta respondió con error '.$response->status().'.');
        }

        return $response->body();
    }

    /**
     * Lee varias páginas a la vez, en grupos de «concurrency» con una pausa entre grupos. Lo que
     * falle se reintenta una vez de a una; si sigue fallando queda en null.
     *
     * @param  array<array-key, array{params: array<string, string>, path: string}>  $requests
     * @param  bool  $productPaths  La clave de cada solicitud es el id del producto (ficha «product/{id}»).
     * @return array<array-key, ?string>
     */
    private function pages(string $slug, array $requests, bool $productPaths = false): array
    {
        $bodies = [];
        $batch = max(1, (int) config('icomez.treinta.concurrency', 4));

        foreach (array_chunk($requests, $batch, true) as $chunk) {
            usleep(max(0, (int) config('icomez.treinta.pause_ms', 250)) * 1000);

            $responses = Http::pool(function (Pool $pool) use ($chunk, $slug, $productPaths): array {
                $calls = [];

                foreach ($chunk as $key => $request) {
                    $path = $productPaths ? 'product/'.rawurlencode((string) $key) : $request['path'];
                    $calls[] = $pool->as((string) $key)->timeout(30)->withUserAgent(self::USER_AGENT)->get($this->url($slug, $path), $request['params']);
                }

                return $calls;
            });

            foreach ($chunk as $key => $request) {
                $response = $responses[(string) $key] ?? null;

                if ($response instanceof Response && $response->successful()) {
                    $bodies[$key] = $response->body();

                    continue;
                }

                try {
                    $bodies[$key] = $this->page($slug, $request['params'], $productPaths ? 'product/'.rawurlencode((string) $key) : $request['path']);
                } catch (Throwable) {
                    $bodies[$key] = null;
                }
            }
        }

        return $bodies;
    }

    private function url(string $slug, string $path): string
    {
        return 'https://'.self::HOST.'/'.$slug.($path !== '' ? '/'.$path : '');
    }
}
