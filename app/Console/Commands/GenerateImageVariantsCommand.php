<?php

namespace App\Console\Commands;

use App\Jobs\GenerateImageVariants;
use App\Models\ProductImage;
use Illuminate\Console\Command;

/**
 * Pone en cola las fotos de producto que aún no tienen versiones livianas (D-54). Corre solo
 * cada media hora por tandas; también se puede correr a mano para terminar más rápido:
 *   php artisan icomez:optimizar-fotos --limit=5000
 */
class GenerateImageVariantsCommand extends Command
{
    protected $signature = 'icomez:optimizar-fotos
        {--limit=600 : Cuántas fotos poner en cola en esta tanda}
        {--sync : Procesarlas aquí mismo en vez de en la cola}';

    protected $description = 'Crea miniaturas y fotos grandes livianas (WebP) de las fotos de producto que aún no las tienen';

    public function handle(): int
    {
        $ids = ProductImage::query()->whereNull('variants_generated_at')
            ->orderByDesc('id')->limit(max(1, (int) $this->option('limit')))->pluck('id');

        foreach ($ids as $id) {
            $this->option('sync') ? GenerateImageVariants::dispatchSync($id) : GenerateImageVariants::dispatch($id);
        }

        $pending = ProductImage::query()->whereNull('variants_generated_at')->count();
        $this->info(($this->option('sync') ? 'Procesadas: ' : 'En cola: ').$ids->count().' fotos. Sin versiones todavía: '.$pending.'.');

        return self::SUCCESS;
    }
}
