<?php

namespace App\Console\Commands;

use App\Domain\Catalog\MediaMigrator;
use Illuminate\Console\Command;

/**
 * Sube a Cloudflare R2 las fotos, videos y archivos privados que hoy están en el disco local,
 * aligerando las fotos en el camino. Se corre una vez desde el computador que tiene los archivos.
 */
class MediaToR2Command extends Command
{
    protected $signature = 'icomez:media-to-r2
        {--private : También copia comprobantes, fotos y firmas de entrega y guías al bucket privado}
        {--dry-run : Solo muestra qué haría, sin subir ni cambiar nada}';

    protected $description = 'Optimiza y sube a Cloudflare R2 los archivos guardados en el disco local';

    public function handle(): int
    {
        foreach ([MediaMigrator::TARGET_PUBLIC, MediaMigrator::TARGET_PRIVATE] as $disk) {
            if (blank(config("filesystems.disks.{$disk}.bucket")) || blank(config("filesystems.disks.{$disk}.key"))) {
                $this->error('Faltan las variables de R2 (R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_ENDPOINT, R2_MEDIA_BUCKET, R2_PRIVATE_BUCKET).');

                return self::FAILURE;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $migrator = new MediaMigrator($dryRun);

        $this->info($dryRun ? 'Simulación: no se sube ni se cambia nada.' : 'Subiendo fotos y videos a R2…');
        $bar = $this->output->createProgressBar($migrator->countPublicImages());
        $migrator->migratePublic(fn () => $bar->advance());
        $bar->finish();
        $this->newLine();

        if ($this->option('private')) {
            $this->info('Copiando archivos privados…');
            $migrator->migratePrivate();
        }

        $totals = $migrator->totals;
        $this->table(['Resultado', 'Cantidad'], [
            ['Subidos a R2', $totals['uploaded']],
            ['Fotos aligeradas (WebP)', $totals['optimized']],
            ['Ya estaban en R2', $totals['skipped']],
            ['No encontrados en el disco', $totals['missing']],
            ['Fallaron (vuelve a correr el comando)', $totals['failed']],
            ['Peso original', round($totals['bytes_before'] / 1_048_576, 1).' MB'],
            ['Peso subido', round($totals['bytes_after'] / 1_048_576, 1).' MB'],
        ]);

        foreach (array_slice($migrator->missingPaths, 0, 20) as $path) {
            $this->warn("No encontrado: {$path}");
        }

        foreach (array_slice($migrator->failedPaths, 0, 10, true) as $path => $reason) {
            $this->error("Falló: {$path} — {$reason}");
        }

        return $totals['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
