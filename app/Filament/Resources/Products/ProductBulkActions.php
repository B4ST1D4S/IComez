<?php

namespace App\Filament\Resources\Products;

use App\Domain\Catalog\Actions\BulkUpdateProducts;
use App\Domain\Catalog\CatalogRuleException;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Spreadsheet;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cambios masivos de productos (ADR-016): categoría en lote, exportar a Excel y
 * actualizar desde Excel (exportas, editas nombre/categoría/precio/destacado y subes).
 */
final class ProductBulkActions
{
    /** Columnas del archivo de actualización masiva (se pueden borrar las que no cambian). */
    public const IMPORT_COLUMNS = ['Código', 'Nombre', 'Categoría', 'Precio', 'Destacado', 'Motivo'];

    public static function changeCategory(): BulkAction
    {
        return BulkAction::make('changeCategory')
            ->label('Cambiar categoría')
            ->icon(Heroicon::OutlinedTag)
            ->visible(fn () => auth()->user()?->can('products.update') ?? false)
            ->schema([
                Select::make('category_id')->label('Nueva categoría')->required()->searchable()
                    ->options(fn () => Category::query()->active()->with('parent')->get()
                        ->mapWithKeys(fn (Category $category) => [$category->id => ($category->parent ? $category->parent->name.' › ' : '').$category->name])
                        ->sort()),
            ])
            ->action(function (Collection $records, array $data): void {
                try {
                    $changed = app(BulkUpdateProducts::class)->changeCategory($records->whereInstanceOf(Product::class), Category::query()->find($data['category_id']), self::user());
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title("Categoría cambiada en {$changed} productos")->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function exportSelected(): BulkAction
    {
        return BulkAction::make('exportSelected')->label('Exportar a Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
            ->action(fn (Collection $records) => self::export($records->whereInstanceOf(Product::class)));
    }

    public static function importFromSpreadsheet(): Action
    {
        return Action::make('importSpreadsheet')
            ->label('Actualizar desde Excel')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->visible(fn () => auth()->user()?->can('products.update') ?? false)
            ->modalHeading('Actualizar productos desde Excel')
            ->modalDescription('1) Exporta los productos. 2) Edita en Excel las columnas Nombre, Categoría, Precio o Destacado (Sí/No); borra las que no quieras tocar. 3) Sube el archivo. El código identifica el producto. Los precios bajo el mínimo exigen permiso y la columna «Motivo».')
            ->schema([
                FileUpload::make('file')->label('Archivo .xlsx o .csv')->required()->disk('local')->directory('product-imports')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain', 'application/vnd.ms-excel'])
                    ->maxSize(5120),
            ])
            ->action(function (array $data): void {
                $path = (string) $data['file'];
                $absolute = Storage::disk('local')->path($path);

                try {
                    $rows = Spreadsheet::read($absolute, pathinfo($path, PATHINFO_EXTENSION));
                    $report = app(BulkUpdateProducts::class)->fromRows($rows, self::user());
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                } catch (\Throwable $exception) {
                    report($exception);
                    Notification::make()->danger()->title('No se pudo leer el archivo')->body('Usa el archivo exportado desde aquí, en formato .xlsx o .csv.')->send();

                    return;
                } finally {
                    Storage::disk('local')->delete($path);
                }

                $errors = $report['errors'];

                Notification::make()
                    ->status($errors === [] ? 'success' : 'warning')
                    ->title("{$report['updated']} productos actualizados · {$report['unchanged']} sin cambios")
                    ->body($errors === [] ? null : count($errors)." filas con problema:\n".implode("\n", array_slice($errors, 0, 8)).(count($errors) > 8 ? "\n…" : ''))
                    ->when($errors !== [], fn (Notification $notification) => $notification->persistent())
                    ->send();
            });
    }

    /**
     * Exporta productos en el formato que acepta «Actualizar desde Excel», más columnas de
     * consulta (estado, costo y precio sugerido solo con permiso de costos).
     *
     * @param  iterable<Product>  $products
     */
    public static function export(iterable $products): StreamedResponse
    {
        $canSeeCosts = auth()->user()?->can('offers.view_costs') ?? false;
        $headers = [...array_slice(self::IMPORT_COLUMNS, 0, 5), 'Estado', 'Marca', 'Proveedor'];

        if ($canSeeCosts) {
            array_push($headers, 'Costo', 'Precio sugerido', 'Margen %');
        }

        $rows = (function () use ($products, $canSeeCosts) {
            foreach ($products as $product) {
                $variant = $product->defaultVariant;
                $offer = $variant?->costOffer();
                $row = [
                    $product->code,
                    $product->name,
                    $product->category?->name,
                    $variant?->price,
                    $product->is_featured ? 'Sí' : 'No',
                    $product->status->getLabel(),
                    $product->brand?->name,
                    $canSeeCosts ? $offer?->supplier->name : null,
                ];

                if ($canSeeCosts) {
                    $breakdown = ProductsTable::breakdown($product);
                    array_push($row, $offer?->cost, $breakdown?->minimumPrice, $variant?->price !== null && $breakdown !== null ? $breakdown->analyze($variant->price)['margin_percent'] : null);
                }

                yield $row;
            }
        })();

        return Spreadsheet::download('productos', $headers, $rows);
    }

    private static function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
