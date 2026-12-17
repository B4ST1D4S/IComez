<?php

use App\Jobs\DownloadCatalogImages;
use App\Models\Product;
use App\Support\ImageOptimizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Crea una foto de prueba con degradado y ruido, parecida a una foto real.
 */
function samplePhoto(int $width, int $height, string $format = 'jpg'): string
{
    $image = imagecreatetruecolor($width, $height);

    for ($x = 0; $x < $width; $x += 4) {
        for ($y = 0; $y < $height; $y += 4) {
            $color = imagecolorallocate($image, ($x * 7 + $y) % 256, ($y * 3) % 256, ($x + $y * 5 + random_int(0, 30)) % 256);
            imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, (int) $color);
        }
    }

    ob_start();
    $format === 'png' ? imagepng($image) : imagejpeg($image, null, 95);

    return (string) ob_get_clean();
}

it('convierte la foto a WebP más liviana sin cambiar su resolución', function () {
    $jpeg = samplePhoto(1200, 900);

    $result = ImageOptimizer::optimize($jpeg, 'jpg');
    $size = getimagesizefromstring($result['body']);

    expect($result['optimized'])->toBeTrue()
        ->and($result['extension'])->toBe('webp')
        ->and(strlen($result['body']))->toBeLessThan(strlen($jpeg))
        ->and([$size[0], $size[1]])->toBe([1200, 900]);
});

it('solo achica las fotos que pasan del tamaño máximo, conservando la proporción', function () {
    $result = ImageOptimizer::optimize(samplePhoto(3000, 1500), 'jpg');
    $size = getimagesizefromstring($result['body']);

    expect([$size[0], $size[1]])->toBe([ImageOptimizer::MAX_SIDE, 1000]);
});

it('conserva la transparencia de los PNG', function () {
    $image = imagecreatefromstring(samplePhoto(600, 600, 'png'));
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefilledrectangle($image, 0, 0, 99, 99, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $result = ImageOptimizer::optimize($png, 'png');
    $webp = imagecreatefromstring($result['body']);

    expect($result['extension'])->toBe('webp')
        ->and(imagecolorsforindex($webp, imagecolorat($webp, 5, 5))['alpha'])->toBe(127);
});

it('deja intactos los GIF y lo que no es una imagen', function () {
    expect(ImageOptimizer::optimize('GIF89a...', 'gif'))->toBe(['body' => 'GIF89a...', 'extension' => 'gif', 'optimized' => false])
        ->and(ImageOptimizer::optimize('no es imagen', 'jpg')['optimized'])->toBeFalse();
});

it('guarda las fotos sincronizadas del proveedor ya optimizadas', function () {
    actingAsRole('purchasing');
    Storage::fake('media');
    $product = Product::factory()->create();
    $jpeg = samplePhoto(1600, 1600);
    Http::fake(['*.digitaloceanspaces.com/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);

    (new DownloadCatalogImages($product->id, ['https://vercatalogo101.nyc3.digitaloceanspaces.com/images/a.jpg']))->handle();

    $path = $product->images()->sole()->path;
    $stored = Storage::disk('media')->get($path);

    expect($path)->toEndWith('.webp')
        ->and(strlen($stored))->toBeLessThan(strlen($jpeg))
        ->and(array_slice(getimagesizefromstring($stored), 0, 2))->toBe([1600, 1600]);
});

it('cada foto nueva recibe miniatura de 600 px y foto grande de 1400 px, sin tocar la original (D-54)', function () {
    Storage::fake('media');
    actingAsRole('admin');
    $product = Product::factory()->create();
    Storage::disk('media')->put('products/demo/foto.jpg', samplePhoto(2400, 1800));

    // Al crearse, el trabajo corre (en pruebas la cola es inmediata).
    $image = $product->images()->create(['path' => 'products/demo/foto.jpg', 'sort_order' => 0])->refresh();

    expect($image->variants_generated_at)->not->toBeNull()
        ->and($image->thumb_path)->toBe('products/demo/v/foto-600.webp')
        ->and($image->large_path)->toBe('products/demo/v/foto-1400.webp')
        ->and(Storage::disk('media')->exists('products/demo/foto.jpg'))->toBeTrue();

    [$thumbWidth] = getimagesizefromstring(Storage::disk('media')->get($image->thumb_path));
    [$largeWidth] = getimagesizefromstring(Storage::disk('media')->get($image->large_path));
    expect($thumbWidth)->toBe(600)->and($largeWidth)->toBe(1400)
        ->and($image->thumbUrl())->toEndWith('foto-600.webp')
        ->and($image->url())->toEndWith('foto-1400.webp')
        ->and($image->originalUrl())->toEndWith('foto.jpg');
});

it('si la foto no se puede leer, la tienda sigue con la original y no se reintenta siempre (D-54)', function () {
    Storage::fake('media');
    actingAsRole('admin');
    $image = Product::factory()->create()->images()->create(['path' => 'products/no-existe.jpg', 'sort_order' => 0])->refresh();

    expect($image->variants_generated_at)->not->toBeNull()
        ->and($image->thumb_path)->toBeNull()
        ->and($image->thumbUrl())->toEndWith('products/no-existe.jpg');

    $this->artisan('icomez:optimizar-fotos', ['--sync' => true])->expectsOutputToContain('Sin versiones todavía: 0')->assertSuccessful();
});
