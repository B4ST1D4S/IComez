<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Organization;
use App\Support\CurrentOrganization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Categorías iniciales de referencia (sección 9). Son datos editables desde el panel,
 * no reglas de código. Solo se crean si la organización no tiene categorías.
 */
class CategorySeeder extends Seeder
{
    private const INITIAL = [
        'Tecnología', 'Juguetes', 'Hogar y cocina', 'Automotriz', 'Belleza y cuidado personal',
        'Barbería', 'Salud y bienestar', 'Deportes y entretenimiento', 'Moda y accesorios',
        'Herramientas', 'Mascotas', 'Oficina y papelería', 'Otros',
    ];

    public function run(): void
    {
        $organization = Organization::query()->where('slug', config('icomez.storefront_organization'))->firstOrFail();
        app(CurrentOrganization::class)->set($organization);

        if (Category::query()->exists()) {
            return;
        }

        foreach (self::INITIAL as $index => $name) {
            Category::query()->create([
                'name' => $name,
                'slug' => Str::slug($name),
                'sort_order' => $index,
                'is_active' => true,
            ]);
        }
    }
}
