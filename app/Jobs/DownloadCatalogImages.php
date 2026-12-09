<?php

namespace App\Jobs;

use App\Domain\CatalogSync\TreintaClient;
use App\Domain\CatalogSync\VercatalogoParser;
use App\Models\Product;
use App\Support\CurrentOrganization;
use App\Support\ImageOptimizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Descarga una copia de las fotos del catálogo del proveedor al almacenamiento de IComez,
 * para que la tienda no dependa de su servidor y el equipo pueda cambiarlas (ADR-010).
 * Solo acepta imágenes del almacenamiento de vercatalogo o de Treinta (cdn.treinta.co), de máximo 5 MB.
 * Antes de guardarlas las aligera con {@see ImageOptimizer} (WebP de calidad alta, misma resolución).
 */
class DownloadCatalogImages implements ShouldQueue
{
    use Queueable;

    private const MAX_BYTES = 5 * 1024 * 1024;

    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    public int $tries = 3;

    public int $backoff = 60;

    /** @param list<string> $urls */
    public function __construct(public int $productId, public array $urls) {}

    public function handle(): void
    {
        $product = Product::withoutGlobalScopes()->find($this->productId);

        // Si el equipo ya cargó fotos propias, no se tocan.
        if ($product === null || $product->images()->exists()) {
            return;
        }

        app(CurrentOrganization::class)->set($product->organization);
        $disk = Storage::disk(config('filesystems.catalog_disk', 'public'));

        foreach ($this->urls as $position => $url) {
            if (! $this->isAllowed($url)) {
                continue;
            }

            try {
                $response = Http::timeout(20)->withUserAgent('IComez-CatalogSync/1.0')->get($url);
            } catch (Throwable $exception) {
                Log::warning('No se pudo descargar la imagen del proveedor', ['url' => $url, 'error' => $exception->getMessage()]);

                continue;
            }

            $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $body = $response->body();

            if (! $response->successful() || ! isset(self::EXTENSIONS[$type]) || strlen($body) > self::MAX_BYTES || @getimagesizefromstring($body) === false) {
                continue;
            }

            $image = ImageOptimizer::optimize($body, self::EXTENSIONS[$type]);
            $path = 'products/'.$product->code.'/'.Str::lower(Str::random(12)).'.'.$image['extension'];
            $disk->put($path, $image['body'], 'public');

            $product->images()->create(['path' => $path, 'alt' => $product->name, 'sort_order' => $position]);
        }
    }

    private function isAllowed(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return (str_starts_with($url, 'https://') && is_string($host) && str_ends_with($host, VercatalogoParser::IMAGE_HOST_SUFFIX))
            || TreintaClient::isImageAllowed($url);
    }
}
