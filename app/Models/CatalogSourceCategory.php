<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Categoría del catálogo del proveedor y a qué categoría de IComez va. Solo se importan
 * productos nuevos de las categorías con import_enabled; las demás solo se cuentan.
 *
 * @property int $id
 * @property int $catalog_source_id
 * @property string $external_name
 * @property ?int $category_id
 * @property bool $import_enabled
 * @property int $products_seen
 * @property bool $auto_publish Publica solo lo nuevo (ADR-018)
 * @property-read CatalogSource $source
 * @property-read ?Category $category
 */
#[Fillable(['external_name', 'category_id', 'import_enabled', 'products_seen', 'auto_publish'])]
class CatalogSourceCategory extends Model
{
    /** Nombre para productos que el proveedor no clasificó. */
    public const UNCATEGORIZED = 'SIN CATEGORÍA';

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['import_enabled' => false, 'products_seen' => 0, 'auto_publish' => false];

    protected function casts(): array
    {
        return [
            'auto_publish' => 'boolean',
            'import_enabled' => 'boolean',
            'products_seen' => 'integer',
        ];
    }

    /** @return BelongsTo<CatalogSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(CatalogSource::class, 'catalog_source_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
