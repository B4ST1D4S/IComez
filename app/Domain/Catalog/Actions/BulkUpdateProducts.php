<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Pricing\InvalidPricingException;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cambios masivos de productos (ADR-016): categoría en lote y actualización desde una
 * hoja de Excel (código, nombre, categoría, precio, destacado). Cada precio pasa por
 * UpdateVariantPrice, así que respeta el mínimo (bajo el mínimo exige permiso y la columna
 * «Motivo»), los permisos y deja historial.
 * Una fila con error no detiene las demás: se reporta con su número.
 */
class BulkUpdateProducts
{
    public function __construct(private UpdateVariantPrice $updatePrice) {}

    /**
     * @param  iterable<Product>  $products
     * @return int Productos cambiados.
     */
    public function changeCategory(iterable $products, ?Category $category, User $user): int
    {
        if (! $user->can('products.update')) {
            throw new CatalogRuleException('No tienes permiso para editar productos.');
        }

        $changed = 0;

        foreach ($products as $product) {
            if ($product->category_id !== $category?->id) {
                $product->update(['category_id' => $category?->id]);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * Edición en lote desde el panel: solo cambia lo que viene con valor.
     *
     * @param  iterable<Product>  $products
     * @param  array{category_id?: ?int, margin_percent?: ?string, margin_amount?: ?int, is_featured?: ?bool}  $changes
     * @return int Productos cambiados.
     */
    public function applyToMany(iterable $products, array $changes, User $user): int
    {
        if (! $user->can('products.update')) {
            throw new CatalogRuleException('No tienes permiso para editar productos.');
        }

        $attributes = array_filter([
            'category_id' => $changes['category_id'] ?? null,
            'is_featured' => $changes['is_featured'] ?? null,
        ], fn ($value) => $value !== null);

        // Ganancia: % o pesos fijos (uno reemplaza al otro, ADR-012).
        if (($changes['margin_percent'] ?? null) !== null) {
            $attributes += ['margin_percent' => $changes['margin_percent'], 'margin_amount' => null];
        } elseif (($changes['margin_amount'] ?? null) !== null) {
            $attributes += ['margin_amount' => $changes['margin_amount'], 'margin_percent' => null];
        }

        if ($attributes === []) {
            return 0;
        }

        return DB::transaction(function () use ($products, $attributes): int {
            $changed = 0;

            foreach ($products as $product) {
                $product->fill($attributes);

                if ($product->isDirty()) {
                    $product->save();
                    $changed++;
                }
            }

            return $changed;
        });
    }

    /**
     * @param  list<array<string, string>>  $rows  Filas con encabezados normalizados (Spreadsheet::read).
     * @return array{updated: int, unchanged: int, errors: list<string>}
     */
    public function fromRows(array $rows, User $user): array
    {
        if (! $user->can('products.update')) {
            throw new CatalogRuleException('No tienes permiso para editar productos.');
        }

        $categories = Category::query()->get()->keyBy(fn (Category $category) => self::normalize($category->name));
        $report = ['updated' => 0, 'unchanged' => 0, 'errors' => []];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $code = mb_strtoupper(trim($row['codigo'] ?? ''));

            if ($code === '') {
                $report['errors'][] = "Fila {$line}: falta el código del producto.";

                continue;
            }

            $product = Product::query()->with(['defaultVariant.offers', 'organization', 'category.parent'])->where('code', $code)->first();

            if ($product === null) {
                $report['errors'][] = "Fila {$line}: no existe el producto {$code}.";

                continue;
            }

            try {
                $changed = DB::transaction(fn (): bool => $this->applyRow($product, $row, $categories, $user));
                $changed ? $report['updated']++ : $report['unchanged']++;
            } catch (CatalogRuleException|InvalidPricingException $exception) {
                $report['errors'][] = "Fila {$line} ({$code}): {$exception->getMessage()}";
            }
        }

        return $report;
    }

    /**
     * @param  array<string, string>  $row
     * @param  Collection<string, Category>  $categories
     */
    private function applyRow(Product $product, array $row, Collection $categories, User $user): bool
    {
        $changes = [];

        if (filled($row['nombre'] ?? null) && trim($row['nombre']) !== $product->name) {
            $changes['name'] = Str::limit(trim($row['nombre']), 180, '');
        }

        if (filled($row['categoria'] ?? null)) {
            $category = $categories->get(self::normalize($row['categoria']))
                ?? throw new CatalogRuleException("No existe la categoría «{$row['categoria']}».");

            if ($category->id !== $product->category_id) {
                $changes['category_id'] = $category->id;
            }
        }

        if (filled($row['destacado'] ?? null)) {
            $featured = in_array(self::normalize($row['destacado']), ['si', 's', 'x', '1', 'true'], true);

            if ($featured !== $product->is_featured) {
                $changes['is_featured'] = $featured;
            }
        }

        if ($changes !== []) {
            $product->update($changes);
        }

        $priceChanged = false;
        $rawPrice = preg_replace('/[^\d]/', '', $row['precio'] ?? '') ?? '';

        if ($rawPrice !== '' && $product->defaultVariant !== null && (int) $rawPrice !== $product->defaultVariant->price) {
            $variant = $product->defaultVariant;
            $variant->setRelation('product', $product);
            $this->updatePrice->handle($variant, (int) $rawPrice, $user, filled($row['motivo'] ?? null) ? trim($row['motivo']) : null);
            $priceChanged = true;
        }

        return $changes !== [] || $priceChanged;
    }

    private static function normalize(string $value): string
    {
        return (string) Str::of($value)->ascii()->lower()->squish();
    }
}
