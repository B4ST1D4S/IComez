<?php

namespace App\Filament\Resources\Products;

use App\Domain\Analytics\Period;
use App\Domain\Catalog\Actions\ApplyMarginTiers;
use App\Domain\Catalog\Actions\BulkUpdateProducts;
use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Catalog\ProductPromotions;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Jobs\ApplyMarginTiersJob;
use App\Jobs\ApplyPromotionJob;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Spreadsheet;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cambios masivos de productos (ADR-016): categoría en lote, promociones (ADR-021),
 * exportar a Excel y actualizar desde Excel (exportas, editas nombre/categoría/precio/destacado y subes).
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

    /**
     * Une productos repetidos (D-35): eliges cuál queda y los demás se le suman con sus
     * proveedores, fotos y estadísticas. El cliente verá uno solo.
     */
    public static function merge(): BulkAction
    {
        return BulkAction::make('merge')
            ->label('Unir productos repetidos')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('primary')
            ->visible(fn () => ($user = auth()->user()) instanceof User && $user->can('products.update') && $user->can('products.delete'))
            ->modalHeading('Unir productos repetidos')
            ->modalDescription('El cliente verá un solo producto. Por dentro quedan todos los proveedores y se le compra al más barato que tenga existencias; si se agota, sigue con el siguiente. Los demás quedan archivados y su enlace lleva al que queda.')
            ->modalSubmitActionLabel('Unir')
            ->schema(fn (Collection $records) => [
                Radio::make('target')->label('¿Cuál producto queda en la tienda?')->required()
                    ->options(fn () => $records->whereInstanceOf(Product::class)->mapWithKeys(fn (Product $product) => [$product->id => self::mergeOptionLabel($product)])->all())
                    ->default(fn () => ($records->whereInstanceOf(Product::class)->firstWhere('status', ProductStatus::Published) ?? $records->first())?->getKey()),
            ])
            ->action(function (Collection $records, array $data): void {
                $products = $records->whereInstanceOf(Product::class);

                if ($products->count() < 2) {
                    Notification::make()->warning()->title('Selecciona al menos dos productos para unirlos.')->send();

                    return;
                }

                $target = $products->firstWhere('id', (int) $data['target']);

                try {
                    $result = app(MergeProducts::class)->handle($target, $products, self::user());
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()
                    ->title($result['products'] === 1 ? '1 producto unido' : "{$result['products']} productos unidos")
                    ->body("Quedó «{$target->name}» con {$result['offers']} ".($result['offers'] === 1 ? 'oferta' : 'ofertas').' de proveedor más y '.$result['images'].' '.($result['images'] === 1 ? 'foto' : 'fotos').'.')
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function mergeOptionLabel(Product $product): string
    {
        $product->loadMissing('defaultVariant.offers.supplier');
        $suppliers = $product->defaultVariant?->offers->where('is_active', true)->map(fn ($offer) => $offer->supplier->short_code ?? $offer->supplier->name)->filter()->unique()->implode(', ');
        $price = $product->defaultVariant?->price;

        return collect([
            $product->code,
            $product->name,
            $suppliers !== '' && $suppliers !== null ? $suppliers : null,
            $price !== null ? '$'.number_format($price, 0, ',', '.') : 'sin precio',
            $product->status->getLabel(),
        ])->filter()->implode(' · ');
    }

    /** Hasta cuántos productos se aplican al instante; más que eso va a segundo plano. */
    public const MARGIN_TIERS_NOW_LIMIT = 25;

    /**
     * Ganancia por rangos de costo: % según el costo de cada producto, precio sugerido y,
     * si se pide, publicación. Los rangos vienen llenos con la recomendación y se pueden editar.
     */
    public static function marginTiers(): BulkAction
    {
        return BulkAction::make('marginTiers')
            ->label('Ganancia por rangos de costo')
            ->icon(Heroicon::OutlinedChartBar)
            ->color('success')
            ->visible(function (): bool {
                $user = auth()->user();

                return $user instanceof User && $user->can('products.update') && $user->can('prices.update');
            })
            ->modalHeading('Ganancia por rangos de costo')
            ->modalDescription(fn () => 'A cada producto le pone el % de su rango de costo (sobre el precio de venta) y el precio sugerido. Redondeo actual: '
                .self::user()->organization->price_rounding->getLabel().' (se cambia en Configuración comercial). Después puedes ajustar cualquier producto en su ficha.')
            ->schema([
                Repeater::make('tiers')->label('Rangos')
                    ->default(ApplyMarginTiers::DEFAULT_TIERS)
                    ->schema([
                        TextInput::make('from')->label('Costo desde ($)')->numeric()->minValue(0)->required(),
                        TextInput::make('percent')->label('Ganancia %')->numeric()->minValue(1)->maxValue(95)->required()->suffix('%'),
                    ])
                    ->columns(2)
                    ->reorderable(false)
                    ->addActionLabel('Agregar rango')
                    ->minItems(1),
                Toggle::make('protect_steps')->label('Escalón protegido')->default(true)
                    ->helperText('Un producto nunca queda más barato que uno de menor costo del rango anterior.'),
                Toggle::make('publish')->label('Publicar de una vez')->default(false)
                    ->helperText('Solo los que cumplan lo necesario para publicar (foto, categoría…). Los demás quedan con precio, sin publicar.'),
            ])
            ->action(function (Collection $records, array $data): void {
                $products = $records->whereInstanceOf(Product::class);
                $user = self::user();
                $protect = (bool) ($data['protect_steps'] ?? true);
                $publish = (bool) ($data['publish'] ?? false);

                try {
                    $tiers = ApplyMarginTiers::normalizeTiers(array_values((array) $data['tiers']));

                    if ($products->count() > self::MARGIN_TIERS_NOW_LIMIT) {
                        if (! $user->can('products.update') || ! $user->can('prices.update')) {
                            throw new CatalogRuleException('No tienes permiso para cambiar la ganancia y los precios.');
                        }

                        ApplyMarginTiersJob::dispatch($products->modelKeys(), $tiers, $user->id, $protect, $publish);
                        Notification::make()->success()
                            ->title("Aplicando la ganancia a {$products->count()} productos")
                            ->body('Se hace en segundo plano y tarda unos minutos. Recarga la página para ver los precios.')
                            ->send();

                        return;
                    }

                    $result = app(ApplyMarginTiers::class)->handle($products, $tiers, $user, $protect, $publish);
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                $failed = $result['failed'];
                Notification::make()
                    ->status($failed === [] ? 'success' : 'warning')
                    ->title("Ganancia aplicada a {$result['priced']} productos".($publish ? " · {$result['published']} publicados" : ''))
                    ->body(collect([
                        $result['protected'] > 0 ? "{$result['protected']} con escalón protegido." : null,
                        $failed === [] ? null : 'No se pudo con '.count($failed).":\n".implode("\n", array_slice($failed, 0, 6)),
                    ])->filter()->implode("\n"))
                    ->when($failed !== [], fn (Notification $notification) => $notification->persistent())
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /** Hasta cuántos productos se ponen en promoción al instante; más va a segundo plano. */
    public const PROMOTION_NOW_LIMIT = 50;

    /**
     * Pone en promoción los productos elegidos (ADR-021): % de descuento y fechas
     * opcionales. La tienda muestra el precio antes tachado y -X %.
     */
    public static function promote(): BulkAction
    {
        return BulkAction::make('promote')
            ->label('Poner en promoción')
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->color('danger')
            ->visible(fn () => self::canPromote())
            ->modalHeading('Poner en promoción')
            ->modalDescription('El precio actual queda como «precio antes» y baja el %. Nunca baja del costo. Sin fechas, empieza ya y dura hasta que la quites.')
            ->modalSubmitActionLabel('Aplicar descuento')
            ->modalWidth('lg')
            ->schema([
                ToggleButtons::make('percent')->label('Descuento')->inline()->required()->default('20')
                    ->options(['10' => '10 %', '15' => '15 %', '20' => '20 %', '25' => '25 %', '30' => '30 %', '40' => '40 %', '50' => '50 %', 'other' => 'Otro'])
                    ->live(),
                TextInput::make('custom_percent')->label('Otro %')->numeric()->minValue(1)->maxValue(90)->suffix('%')
                    ->visible(fn ($get) => $get('percent') === 'other')->required(fn ($get) => $get('percent') === 'other'),
                Grid::make(2)->schema([
                    DateTimePicker::make('starts_at')->label('Empieza')->seconds(false)->native(false)->timezone(Period::TIMEZONE)->placeholder('Ahora'),
                    DateTimePicker::make('ends_at')->label('Termina')->seconds(false)->native(false)->timezone(Period::TIMEZONE)->placeholder('Sin fecha de fin'),
                ]),
            ])
            ->action(function (Collection $records, array $data): void {
                $products = $records->whereInstanceOf(Product::class);
                $user = self::user();
                $percent = (string) ($data['percent'] === 'other' ? $data['custom_percent'] : $data['percent']);
                $startsAt = filled($data['starts_at'] ?? null) ? CarbonImmutable::parse($data['starts_at']) : null;
                $endsAt = filled($data['ends_at'] ?? null) ? CarbonImmutable::parse($data['ends_at']) : null;
                $until = $endsAt !== null ? ' hasta el '.$endsAt->timezone(Period::TIMEZONE)->translatedFormat('j M, g:i a') : '';

                try {
                    if ($products->count() > self::PROMOTION_NOW_LIMIT) {
                        if (! self::canPromote()) {
                            throw new CatalogRuleException('No tienes permiso para poner promociones.');
                        }

                        ApplyPromotionJob::dispatch($products->modelKeys(), $percent, $startsAt?->toIso8601String(), $endsAt?->toIso8601String(), $user->id);
                        Notification::make()->success()->title("Aplicando -{$percent} % a {$products->count()} productos{$until}")
                            ->body('Se hace en segundo plano en un par de minutos. Recarga la página para ver los precios.')->send();

                        return;
                    }

                    $result = app(ProductPromotions::class)->apply($products, $percent, $startsAt, $endsAt, $user);
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                $title = $result['scheduled'] > 0 && $result['applied'] + $result['adjusted'] === 0
                    ? "Promoción -{$percent} % programada en {$result['scheduled']} productos"
                    : 'Promoción -'.$percent.' % aplicada a '.($result['applied'] + $result['adjusted']).' productos'.$until;

                Notification::make()
                    ->status($result['skipped'] > 0 ? 'warning' : 'success')
                    ->title($title)
                    ->body(collect([
                        $result['adjusted'] > 0 ? "{$result['adjusted']} con menos descuento para no bajar del costo." : null,
                        $result['skipped'] > 0 ? "{$result['skipped']} sin promoción: el descuento los dejaba con pérdida." : null,
                        $result['scheduled'] > 0 && $startsAt !== null ? 'Empieza sola el '.$startsAt->timezone(Period::TIMEZONE)->translatedFormat('j M, g:i a').'.' : null,
                    ])->filter()->implode("\n") ?: null)
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function removePromotion(): BulkAction
    {
        return BulkAction::make('removePromotion')
            ->label('Quitar promoción')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('gray')
            ->visible(fn () => self::canPromote())
            ->requiresConfirmation()
            ->modalHeading('Quitar promoción')
            ->modalDescription('Vuelven a su precio normal y se borra el «precio antes». Las promociones programadas se cancelan.')
            ->action(function (Collection $records): void {
                try {
                    $removed = app(ProductPromotions::class)->remove($records->whereInstanceOf(Product::class), self::user());
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title($removed > 0 ? "Promoción quitada en {$removed} variantes" : 'Ninguno estaba en promoción')->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function canPromote(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('prices.update') && $user->can('prices.below_minimum');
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
