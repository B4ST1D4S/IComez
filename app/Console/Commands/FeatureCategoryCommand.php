<?php

namespace App\Console\Commands;

use App\Domain\Storefront\Actions\SetSeasonCategory;
use App\Enums\StoreSectionType;
use App\Models\Category;
use App\Models\Organization;
use App\Models\StoreSection;
use App\Support\CurrentOrganization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Categoría de temporada (p. ej. juguetería en diciembre): queda primera en el menú de
 * categorías y en «Todo» sus productos salen más al principio, mezclados con los de las
 * demás categorías. La página de inicio (portada, banners) no se toca.
 *
 * Ejemplos: php artisan icomez:destacar-categoria jugueteria
 *           php artisan icomez:destacar-categoria --quitar
 */
class FeatureCategoryCommand extends Command
{
    protected $signature = 'icomez:destacar-categoria
        {nombre? : Nombre o parte del nombre de la categoría (p. ej. jugueteria)}
        {--quitar : Deja la tienda sin categoría de temporada}';

    protected $description = 'Categoría de temporada: primera en el menú y con más productos al principio de «Todo»';

    public function handle(CurrentOrganization $current, SetSeasonCategory $season): int
    {
        $organization = Organization::query()->where('slug', config('icomez.storefront_organization'))->first();

        if ($organization === null) {
            $this->error('No se encontró la organización de la tienda.');

            return self::FAILURE;
        }

        $current->set($organization);

        if ($this->option('quitar')) {
            $season->handle($organization, null);
            $this->info('Listo: la tienda ya no tiene categoría de temporada; «Todo» vuelve a mezclar sin preferencia.');

            return self::SUCCESS;
        }

        if (blank($this->argument('nombre'))) {
            $this->error('Escribe la categoría, p. ej.: php artisan icomez:destacar-categoria jugueteria');

            return self::FAILURE;
        }

        $term = mb_strtolower(str_replace(['í', 'é', 'á', 'ó', 'ú'], ['i', 'e', 'a', 'o', 'u'], (string) $this->argument('nombre')));
        $search = fn (string $text) => Category::query()->where('is_active', true)
            ->whereRaw("translate(lower(name), 'áéíóú', 'aeiou') like ?", ['%'.$text.'%'])
            ->orderByRaw('parent_id is not null')->orderBy('name')->get();
        // «jugueteria» también encuentra «Juguetes»: si no hay coincidencia exacta, se busca por la raíz.
        $matches = $search($term);

        if ($matches->isEmpty() && mb_strlen($term) > 6) {
            $matches = $search(mb_substr($term, 0, 6));
        }

        if ($matches->isEmpty()) {
            $this->error("No hay una categoría activa que se llame «{$this->argument('nombre')}».");

            return self::FAILURE;
        }

        if ($matches->count() > 1 && $matches->first()->parent_id !== null) {
            $this->error('Hay varias categorías con ese nombre: '.$matches->pluck('name')->join(', ').'. Escribe el nombre completo.');

            return self::FAILURE;
        }

        /** @var Category $category */
        $category = $matches->first();

        $removed = DB::transaction(function () use ($category, $organization, $season): int {
            $season->handle($organization, $category);

            return $this->removeTopSection($category);
        });

        $this->info("Listo: «{$category->name}» es la categoría de temporada.");
        $this->line('En «Todo» los productos salen mezclados entre categorías, con más de esta al principio. La página de inicio no cambia.');

        if ($removed > 0) {
            $this->line('Se quitó la sección de esta categoría que estaba encima de la portada: el inicio quedó como antes.');
        }

        return self::SUCCESS;
    }

    /**
     * La versión anterior de este comando ponía una sección de la categoría encima de todo
     * el inicio; si sigue ahí (antes que cualquier otra sección), se quita.
     */
    private function removeTopSection(Category $category): int
    {
        $section = StoreSection::query()->where('type', StoreSectionType::Category->value)->where('category_id', $category->id)
            ->orderBy('sort_order')->first();

        if ($section === null || StoreSection::query()->whereKeyNot($section->id)->where('sort_order', '<=', $section->sort_order)->exists()) {
            return 0;
        }

        $section->delete();

        return 1;
    }
}
