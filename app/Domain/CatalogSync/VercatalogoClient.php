<?php

namespace App\Domain\CatalogSync;

use App\Models\CatalogSource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Lee los productos del catálogo público autorizado de un proveedor en vercatalogo.com,
 * de la misma forma que lo hace la página del catálogo: abre el enlace, toma la sesión
 * pública que la página entrega y pide los productos por páginas. Solo lectura, a ritmo
 * moderado y únicamente del catálogo registrado en la fuente (ADR-006, ADR-010).
 */
class VercatalogoClient
{
    private const PAGE_SIZE = 50;

    private const MAX_PAGES = 60;

    /**
     * @return list<array<string, mixed>> registros crudos de productos
     */
    public function fetch(CatalogSource $source): array
    {
        if (! $source->isAuthorized()) {
            throw new CatalogSyncException('El proveedor no tiene registrada la autorización para leer su catálogo.');
        }

        $session = $this->openSession($source->url);
        $records = [];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = $this->request($source->url, $session['token'])
                ->get(rtrim((string) config('icomez.vercatalogo.api'), '/').'/'.rawurlencode($session['customer']).'/product/search', [
                    'storage_id' => $session['storage_id'],
                    'custom_order' => 'news',
                    'page' => $page,
                    'limit' => self::PAGE_SIZE,
                ]);

            if ($response->status() === 401) {
                $session = $this->openSession($source->url);
                $page--;

                continue;
            }

            if (! $response->successful()) {
                throw new CatalogSyncException("El catálogo respondió con error {$response->status()} al pedir los productos.");
            }

            $json = $response->json();
            $items = is_array($json) && array_is_list($json) ? $json : (is_array($json['data'] ?? null) ? $json['data'] : null);

            if ($items === null) {
                throw new CatalogSyncException('El catálogo del proveedor cambió de formato; revisa la sincronización.');
            }

            $records = [...$records, ...array_values(array_filter($items, 'is_array'))];

            if (count($items) < self::PAGE_SIZE) {
                break;
            }

            usleep(400_000);
        }

        return $records;
    }

    /**
     * Abre el enlace público y toma la sesión que la página entrega a cualquier visitante.
     *
     * @return array{token: string, customer: string, storage_id: string}
     */
    private function openSession(string $url): array
    {
        if (! str_starts_with($url, 'https://vercatalogo.com/')) {
            throw new CatalogSyncException('La fuente debe ser un enlace https://vercatalogo.com/…');
        }

        try {
            $html = Http::timeout(30)->withUserAgent($this->userAgent())->get($url)->throw()->body();
        } catch (ConnectionException) {
            throw new CatalogSyncException('No se pudo conectar con el catálogo del proveedor.');
        } catch (RequestException $exception) {
            throw new CatalogSyncException("La página del catálogo respondió con error {$exception->response->status()}.");
        }

        if (preg_match('#<script[^>]*id="initial-catalog-data"[^>]*>(.*?)</script>#s', $html, $match) !== 1) {
            throw new CatalogSyncException('La página del catálogo cambió de formato; revisa la sincronización.');
        }

        $data = json_decode(html_entity_decode($match[1]), true);
        $token = $data['session']['token'] ?? null;
        $customer = self::customerFromUrl($url);

        if (! is_string($token) || $token === '' || $customer === '') {
            throw new CatalogSyncException('El catálogo no entregó una sesión válida.');
        }

        return [
            'token' => $token,
            'customer' => $customer,
            'storage_id' => (string) ($data['settings']['settings']['storage_id'] ?? 'GEN'),
        ];
    }

    /**
     * Identificador del catálogo tal como lo usa vercatalogo: el primer segmento del enlace,
     * en minúsculas y solo con letras, números, «_» y «.» (ej. «catalogoviraltechsas01»).
     */
    public static function customerFromUrl(string $url): string
    {
        $segment = explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'))[0];

        return (string) preg_replace('/[^a-z0-9_.]/', '', mb_strtolower($segment));
    }

    private function request(string $referer, string $token): PendingRequest
    {
        return Http::timeout(30)
            ->retry(2, 2000, throw: false)
            ->withUserAgent($this->userAgent())
            ->withHeaders([
                'X-VC-Token' => $token,
                'X-VC-Version' => (string) config('icomez.vercatalogo.client_version'),
                'Referer' => $referer,
                'Accept' => 'application/json',
            ]);
    }

    private function userAgent(): string
    {
        return 'Mozilla/5.0 (compatible; IComez-CatalogSync/1.0)';
    }
}
