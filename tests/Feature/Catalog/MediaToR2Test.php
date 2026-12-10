<?php

use App\Domain\Catalog\MediaMigrator;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\ProductImage;
use App\Support\MediaStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    foreach (['public', 'local', 'r2-media', 'r2-private'] as $disk) {
        Storage::fake($disk);
    }
    config([
        'filesystems.disks.r2-media.bucket' => 'icomez-media', 'filesystems.disks.r2-media.key' => 'k',
        'filesystems.disks.r2-private.bucket' => 'icomez-private', 'filesystems.disks.r2-private.key' => 'k',
    ]);
});

/**
 * Foto de prueba con textura, parecida a una foto real (comprime bien a WebP).
 */
function migratorPhoto(): string
{
    $image = imagecreatetruecolor(800, 600);

    for ($x = 0; $x < 800; $x += 4) {
        for ($y = 0; $y < 600; $y += 4) {
            imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, (int) imagecolorallocate($image, ($x + $y) % 256, ($y * 3) % 256, random_int(0, 255)));
        }
    }

    ob_start();
    imagejpeg($image, null, 95);

    return (string) ob_get_clean();
}

it('aligera las fotos, las sube a R2 y conserva la versión liviana en el disco local', function () {
    actingAsRole('admin');
    $product = Product::factory()->create();
    $jpeg = migratorPhoto();
    Storage::disk('public')->put('products/P1/foto.jpg', $jpeg);
    $image = $product->images()->create(['path' => 'products/P1/foto.jpg', 'alt' => 'x', 'sort_order' => 0]);

    $this->artisan('icomez:media-to-r2')->assertSuccessful();

    expect($image->fresh()->path)->toBe('products/P1/foto.webp');
    Storage::disk('r2-media')->assertExists('products/P1/foto.webp');
    Storage::disk('public')->assertExists(['products/P1/foto.webp', 'products/P1/foto.jpg']);
    expect(strlen(Storage::disk('r2-media')->get('products/P1/foto.webp')))->toBeLessThan(strlen($jpeg));
});

it('se puede repetir sin volver a subir ni recomprimir', function () {
    actingAsRole('admin');
    $product = Product::factory()->create();
    Storage::disk('public')->put('products/P1/foto.jpg', migratorPhoto());
    $product->images()->create(['path' => 'products/P1/foto.jpg', 'alt' => 'x', 'sort_order' => 0]);

    $first = new MediaMigrator;
    $first->migratePublic();
    $second = new MediaMigrator;
    $second->migratePublic();

    expect($first->totals['uploaded'])->toBe(1)
        ->and($second->totals['uploaded'])->toBe(0)
        ->and($second->totals['skipped'])->toBe(1)
        ->and(ProductImage::query()->sole()->path)->toBe('products/P1/foto.webp');
});

it('la simulación no sube ni cambia nada', function () {
    actingAsRole('admin');
    $product = Product::factory()->create();
    Storage::disk('public')->put('products/P1/foto.jpg', migratorPhoto());
    $image = $product->images()->create(['path' => 'products/P1/foto.jpg', 'alt' => 'x', 'sort_order' => 0]);

    $this->artisan('icomez:media-to-r2 --dry-run')->assertSuccessful();

    expect($image->fresh()->path)->toBe('products/P1/foto.jpg');
    Storage::disk('r2-media')->assertMissing(['products/P1/foto.webp', 'products/P1/foto.jpg']);
});

it('copia los videos tal cual y reporta los archivos que faltan', function () {
    actingAsRole('admin');
    $product = Product::factory()->create(['video_path' => 'products/videos/v.mp4']);
    Storage::disk('public')->put('products/videos/v.mp4', 'video');
    $product->images()->create(['path' => 'products/P1/no-existe.jpg', 'alt' => 'x', 'sort_order' => 0]);

    $migrator = new MediaMigrator;
    $migrator->migratePublic();

    Storage::disk('r2-media')->assertExists('products/videos/v.mp4');
    expect($migrator->missingPaths)->toBe(['products/P1/no-existe.jpg']);
});

it('copia los archivos privados solo al bucket privado', function () {
    actingAsRole('admin');
    Storage::disk('local')->put('deliveries/1/foto.jpg', 'foto');
    $delivery = Delivery::factory()->create();
    $delivery->forceFill(['photo_path' => 'deliveries/1/foto.jpg'])->saveQuietly();

    $migrator = new MediaMigrator;
    $migrator->migratePrivate();

    Storage::disk('r2-private')->assertExists('deliveries/1/foto.jpg');
    Storage::disk('r2-media')->assertMissing('deliveries/1/foto.jpg');
});

it('no corre sin las llaves de R2', function () {
    config(['filesystems.disks.r2-media.key' => null]);

    $this->artisan('icomez:media-to-r2')->assertFailed();
});

it('sube las fotos al bucket como privadas: R2 no acepta la ACL pública', function () {
    config(['filesystems.disks.media' => config('filesystems.disks.r2-media') + ['driver' => 's3']]);

    expect(MediaStorage::uploadVisibility())->toBe('private');
});

it('si un archivo falla al subir, lo anota y sigue con los demás', function () {
    actingAsRole('admin');
    $product = Product::factory()->create();
    Storage::disk('public')->put('products/P1/a.webp', 'a');
    Storage::disk('public')->put('products/P1/b.webp', 'b');
    $product->images()->create(['path' => 'products/P1/a.webp', 'alt' => 'x', 'sort_order' => 0]);
    $product->images()->create(['path' => 'products/P1/b.webp', 'alt' => 'x', 'sort_order' => 1]);

    $failing = Mockery::mock(Filesystem::class);
    $failing->shouldReceive('exists')->with('products/P1/a.webp')->andThrow(new RuntimeException('tiempo agotado'));
    $failing->shouldReceive('exists')->with('products/P1/b.webp')->andReturn(false);
    $failing->shouldReceive('put')->once()->with('products/P1/b.webp', 'b');
    Storage::set('r2-media', $failing);

    $migrator = new MediaMigrator;
    $migrator->migratePublic();

    expect($migrator->totals['failed'])->toBe(1)
        ->and($migrator->totals['uploaded'])->toBe(1)
        ->and($migrator->failedPaths)->toHaveKey('products/P1/a.webp');
});
