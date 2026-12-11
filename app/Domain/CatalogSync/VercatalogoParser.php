<?php

namespace App\Domain\CatalogSync;

use App\Domain\Catalog\ProductReference;
use App\Models\CatalogSourceCategory;

/**
 * Convierte la respuesta de productos de vercatalogo.com en ExternalProduct.
 * Ignora registros incompletos (sin referencia, nombre o precio) en vez de fallar. Si el
 * catálogo se importa sin costo (el proveedor no publica precios), el precio en 0 se acepta
 * y el producto llega con costo pendiente.
 */
class VercatalogoParser
{
    /** Imágenes solo del almacenamiento de vercatalogo (evita descargar de sitios arbitrarios). */
    public const IMAGE_HOST_SUFFIX = '.digitaloceanspaces.com';

    /**
     * @param  array<mixed>  $records
     * @return list<ExternalProduct>
     */
    public function parse(array $records, string $priceField = 'pcia', bool $allowMissingPrice = false): array
    {
        $products = [];

        foreach ($records as $record) {
            if (! is_array($record)) {
                continue;
            }

            $product = $this->parseRecord($record, $priceField, $allowMissingPrice);

            if ($product !== null) {
                $products[$product->externalId] = $product;
            }
        }

        return array_values($products);
    }

    /** @param array<string, mixed> $record */
    private function parseRecord(array $record, string $priceField, bool $allowMissingPrice): ?ExternalProduct
    {
        $externalId = trim((string) ($record['idref'] ?? ''));
        $name = $this->cleanText((string) ($record['desccli'] ?? $record['descint'] ?? ''));
        $price = $record[$priceField] ?? null;
        $hasPrice = is_numeric($price) && (float) $price > 0;

        if ($externalId === '' || $name === '' || (! $hasPrice && ! $allowMissingPrice)) {
            return null;
        }

        $custom = is_string($record['custom'] ?? null) ? json_decode($record['custom'], true) : null;
        $custom = is_array($custom) ? $custom : [];

        $category = $this->cleanText((string) ($record['categorias'] ?? ''));

        return new ExternalProduct(
            externalId: mb_substr($externalId, 0, 100),
            name: mb_substr($name, 0, 250),
            category: $category !== '' ? mb_strtoupper($category) : CatalogSourceCategory::UNCATEGORIZED,
            unitCost: $hasPrice ? (int) round((float) $price) : 0,
            packInfo: $this->cleanText((string) ($custom['description'] ?? '')) ?: null,
            imageUrls: $this->images($record, $custom),
            isVisible: (int) ($record['web'] ?? 1) > 0 && ($allowMissingPrice || (int) ($record['mostrar_precio'] ?? 1) === 1),
            reference: $this->reference((string) ($record['etiqueta'] ?? '')),
        );
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $custom
     * @return list<string>
     */
    private function images(array $record, array $custom): array
    {
        $urls = [];

        foreach ($custom['images'] ?? [] as $image) {
            $urls[] = is_array($image) ? (string) ($image['image_url'] ?? '') : '';
        }

        foreach (['url_imagen', 'url_imagen_01', 'url_imagen_02', 'url_imagen_03', 'url_imagen_04', 'url_imagen_05'] as $key) {
            $urls[] = (string) ($record[$key] ?? '');
        }

        $valid = array_filter(array_map('trim', $urls), function (string $url): bool {
            $host = parse_url($url, PHP_URL_HOST);

            return str_starts_with($url, 'https://') && is_string($host) && str_ends_with($host, self::IMAGE_HOST_SUFFIX);
        });

        return array_slice(array_values(array_unique($valid)), 0, 8);
    }

    /**
     * Algunos proveedores usan la etiqueta para la referencia («HK-17PRO»); otros, para el
     * precio de contado («CONTADO 50000»). Solo se toma si parece una referencia.
     */
    private function reference(string $label): ?string
    {
        $label = $this->cleanText($label);

        if ($label === '' || str_contains($label, ' ') || stripos($label, 'contado') !== false || mb_strlen($label) > ProductReference::MAX_LENGTH) {
            return null;
        }

        return preg_match('/\d/u', $label) === 1 && preg_match('/^\d+$/u', $label) !== 1 ? $label : null;
    }

    private function cleanText(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
