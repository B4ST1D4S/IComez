<?php

namespace App\Console\Commands;

use App\Enums\StoreSectionType;
use App\Models\Category;
use App\Models\Organization;
use App\Models\StoreSection;
use App\Support\CurrentOrganization;
use App\Support\StoreSections;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pone una categoría de primera en la tienda (temporada): primera en el menú de
 * categorías y una sección con sus productos de primera en la página de inicio.
 * Después se puede mover o quitar desde «Diseño de la tienda».
 *
 * Ejemplo: php artisan icomez:destacar-categoria jugueteria
 */
class FeatureCategoryCommand extends Command
{
    protected $signature = 'icomez:destacar-categoria
        {nombre : Nombre o parte del nombre de la categoría (p. ej. jugueteria)}
        {--titulo= : Título de la sección (por defecto, el nombre de la categoría)}
        {--cantidad=12 : Cuántos productos mostrar (máximo 24)}';

    protected $description = 'Pone una categoría de primera en el menú y en la página de inicio de la tienda';

    public function handle(CurrentOrganization $current): int
    {
        $organization = Organization::query()->where('slug', config('icomez.storefront_organization'))->first();

        if ($organization === null) {
            $this->error('No se encontró la organización de la tienda.');

            return self::FAILURE;
        }

        $current->set($organization);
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

        DB::transaction(function () use ($category): void {
            // Primera en el menú de categorías (solo si es categoría principal).
            if ($category->parent_id === null) {
                $first = (int) Category::query()->whereNull('parent_id')->whereKeyNot($category->id)->min('sort_order');
                $category->update(['sort_order' => $first - 1]);
            }

            // Si el inicio aún usa el diseño sugerido, se guarda para no perder sus secciones.
            if (! StoreSection::query()->exists()) {
                foreach (StoreSections::suggested() as $attributes) {
                    StoreSection::query()->create($attributes);
                }
            }

            $section = StoreSection::query()->where('type', StoreSectionType::Category->value)->where('category_id', $category->id)->first()
                ?? new StoreSection(['type' => StoreSectionType::Category, 'category_id' => $category->id]);
            $firstSection = (int) StoreSection::query()->whereKeyNot($section->id ?? 0)->min('sort_order');

            $section->fill([
                'title' => $this->option('titulo') ?: $category->name,
                'item_limit' => max(1, min(24, (int) $this->option('cantidad'))),
                'is_active' => true,
                'starts_at' => null,
                'ends_at' => null,
                'sort_order' => $firstSection - 1,
            ])->save();
        });

        $this->info("Listo: «{$category->name}» quedó de primera en el menú y en la página de inicio.");
        $this->line('Para moverla o quitarla después: panel → Diseño de la tienda.');

        return self::SUCCESS;
    }
}
