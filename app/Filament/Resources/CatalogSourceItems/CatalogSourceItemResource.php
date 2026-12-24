<?php

namespace App\Filament\Resources\CatalogSourceItems;

use App\Domain\Catalog\Actions\ApplySuggestedPrice;
use App\Domain\Catalog\CatalogRuleException;
use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\CategorizeCatalogItems;
use App\Domain\CatalogSync\SyncProgress;
use App\Enums\CatalogChangeType;
use App\Filament\Resources\CatalogSourceItems\Pages\ListCatalogSourceItems;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Support\Fields;
use App\Jobs\CategorizeCatalogItemsJob;
use App\Models\CatalogChange;
use App\Models\CatalogSource;
use App\Models\CatalogSourceItem;
use App\Models\Category;
use App\Models\User;
use App\Support\Spreadsheet;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Sincronización de catálogos en una sola pantalla (ADR-016): todo lo que publica el
 * proveedor con sus novedades. Arriba, conteos que filtran con un toque; en cada fila,
 * la categoría de IComez se elige ahí mismo (si no estaba importado, se importa solo).
 * Pensado para usarse desde el celular sin abrir otras pantallas.
 */
class CatalogSourceItemResource extends Resource
{
    protected static ?string $model = CatalogSourceItem::class;

    /** Hasta cuántos productos se organizan al instante; más que eso va a segundo plano (el servidor corta las peticiones largas). */
    public const CATEGORIZE_NOW_LIMIT = 25;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Abastecimiento';

    protected static ?string $modelLabel = 'producto del proveedor';

    protected static ?string $pluralModelLabel = 'productos del proveedor';

    protected static ?string $navigationLabel = 'Sincronización de catálogos';

    protected static ?string $slug = 'sincronizacion';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $count = CatalogSourceItem::query()->withoutCategory()->where('is_visible', true)->count()
            + CatalogSourceItem::query()->withPendingChange([CatalogChangeType::CostUp])->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sin categoría o con subida de costo';
    }

    public static function table(Table $table): Table
    {
        $canSeeCosts = fn (): bool => auth()->user()?->can('offers.view_costs') ?? false;
        $canManage = fn (): bool => auth()->user()?->can('catalog_sync.manage') ?? false;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'offer.variant.product.defaultVariant.offers', 'offer.variant.product.organization', 'offer.variant.product.category.parent',
                'catalogChanges', 'mapping', 'source.supplier',
            ]))
            ->defaultSort('last_seen_at', 'desc')
            // Se actualiza sola (D-62): cada 5 s mientras sincroniza u organiza en segundo plano, y cada 30 s el resto del tiempo.
            ->poll(fn () => self::isWorkingInBackground() ? '5s' : '30s')
            ->searchPlaceholder('Buscar por nombre o referencia')
            ->columns([
                ViewColumn::make('image')->label('')->view('filament.columns.image-preview')->visibleFrom('sm')
                    ->state(fn (CatalogSourceItem $record) => $record->firstImageUrl()),
                TextColumn::make('name')->label('Producto')->searchable(['name', 'external_id'])->sortable()
                    ->weight(FontWeight::SemiBold)->wrap()->lineClamp(3)->extraCellAttributes(['style' => 'min-width:9rem;max-width:22rem'])
                    ->description(fn (CatalogSourceItem $record) => collect([
                        $record->product()->code ?? 'Sin importar',
                        $record->external_category,
                        $record->is_visible ? null : 'agotado',
                        $record->pendingChange()?->type->getLabel(),
                    ])->filter()->implode(' · ')),
                SelectColumn::make('icomez_category')->label('Categoría IComez')
                    ->state(fn (CatalogSourceItem $record) => $record->icomezCategoryId())
                    ->options(fn () => self::categoryOptions())
                    ->placeholder('Elegir categoría…')
                    ->native(false)
                    ->searchableOptions()
                    ->disabled(fn () => ! $canManage())
                    ->updateStateUsing(function (CatalogSourceItem $record, $state): void {
                        $category = filled($state) ? Category::query()->find($state) : null;

                        if ($category === null) {
                            return;
                        }

                        $result = self::categorize(new Collection([$record]), $category, false);

                        if ($result !== null) {
                            Notification::make()->success()
                                ->title($result['imported'] > 0 ? 'Importado en '.$category->name : 'Movido a '.$category->name)
                                ->send();
                        }
                    })
                    ->extraAttributes(['style' => 'min-width:10rem']),
                // Proveedor del catálogo (D-61): siempre a mano desde el ícono de columnas.
                TextColumn::make('supplier')->label('Proveedor')->visible($canSeeCosts)->toggleable()
                    ->state(fn (CatalogSourceItem $record) => $record->source->supplier->name)
                    ->wrap(),
                TextColumn::make('external_category')->label('Categoría del proveedor')->toggleable(isToggledHiddenByDefault: true)->wrap(),
                TextColumn::make('external_id')->label('Referencia del proveedor')->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true)->copyable(),
                TextColumn::make('reported_quantity')->label('Cantidad que reporta')->numeric()->alignEnd()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reference_price')->label('Precio detal del proveedor')->alignEnd()->visible($canSeeCosts)->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => $state !== null ? Fields::cop((int) $state) : null)->placeholder('—'),
                TextColumn::make('last_seen_at')->label('Visto por última vez')->since()->sortable()->dateTimeTooltip('d/m/Y h:i a')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('novelty')->label('Novedad')->badge()->visibleFrom('md')->toggleable()
                    ->state(fn (CatalogSourceItem $record) => $record->pendingChange()?->type)
                    ->tooltip(fn (CatalogSourceItem $record) => $record->pendingChange()?->type->hint())
                    ->placeholder('—'),
                TextColumn::make('unit_cost')->label('Costo')->alignEnd()->sortable()->visible($canSeeCosts)->visibleFrom('md')->toggleable()
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->description(function (CatalogSourceItem $record): ?string {
                        $change = $record->pendingChange();

                        return $change?->old_cost !== null ? 'antes '.Fields::cop($change->old_cost).' ('.self::signed($change->costChangePercent()).' %)' : null;
                    })
                    ->color(fn (CatalogSourceItem $record) => match ($record->pendingChange()?->type) {
                        CatalogChangeType::CostUp => 'danger', CatalogChangeType::CostDown => 'success', default => null,
                    }),
                TextColumn::make('price')->label('Precio de venta')->alignEnd()->weight(FontWeight::Bold)->visibleFrom('md')->toggleable()
                    ->state(fn (CatalogSourceItem $record) => $record->product()?->defaultVariant?->price)
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->placeholder('—')
                    ->color(fn (CatalogSourceItem $record) => $canSeeCosts() && self::isBelowMinimum($record) ? 'danger' : null)
                    ->description(function (CatalogSourceItem $record) use ($canSeeCosts): ?string {
                        $product = $record->product();

                        if (! $canSeeCosts() || $product === null) {
                            return null;
                        }

                        $suggested = ProductsTable::breakdown($product)?->minimumPrice;

                        return match (true) {
                            $suggested === null => null,
                            self::isBelowMinimum($record) => '⚠ bajo el mínimo · sugerido '.Fields::cop($suggested),
                            $suggested !== $product->defaultVariant?->price => 'sugerido '.Fields::cop($suggested),
                            default => null,
                        };
                    }),
                // % de ganancia real (D-67): el mismo «Margen» de Productos (después de IVA y costos).
                TextColumn::make('margin')->label('% de ganancia')->alignCenter()->badge()->visible($canSeeCosts)->visibleFrom('md')->toggleable()
                    ->state(fn (CatalogSourceItem $record) => self::marginPercent($record))
                    ->tooltip('Lo que queda de ganancia sobre el precio de venta, después de IVA, comisiones y costos. Igual al «Margen» de Productos.')
                    ->color(fn (?string $state) => match (true) {
                        $state === null => 'gray',
                        str_starts_with($state, '-') => 'danger',
                        (float) $state === 0.0 => 'warning',
                        default => 'success',
                    })
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('catalog_source_id')->label('Catálogo')
                    ->options(fn () => CatalogSource::query()->with('supplier')->get()->mapWithKeys(fn (CatalogSource $source) => [$source->id => $source->supplier->name])),
                SelectFilter::make('external_category')->label('Categoría del proveedor')->multiple()->searchable()
                    ->options(fn () => CatalogSourceItem::query()->distinct()->orderBy('external_category')->pluck('external_category', 'external_category')),
                // Todos los filtros en un solo panel (D-66): precios, costos, categoría, novedad y estado.
                SelectFilter::make('icomez_category')->label('Categoría IComez')->multiple()->searchable()
                    ->options(fn () => self::categoryOptions())
                    ->query(fn (Builder $query, array $data) => filled($data['values'] ?? null) ? self::whereIcomezCategory($query, array_map('intval', $data['values'])) : $query),
                SelectFilter::make('novelty')->label('Novedad')->multiple()
                    ->options(CatalogChangeType::class)
                    ->query(fn (Builder $query, array $data) => filled($data['values'] ?? null) ? self::whereNovelty($query, $data['values']) : $query),
                self::rangeFilter('sale_price', 'Precio de venta', fn (Builder $query, string $operator, int $value) => $query
                    ->whereHas('offer.variant.product.defaultVariant', fn (Builder $variant) => $variant->where('price', $operator, $value))),
                self::rangeFilter('unit_cost', 'Costo del proveedor', fn (Builder $query, string $operator, int $value) => $query->where('unit_cost', $operator, $value))
                    ->visible($canSeeCosts),
                self::rangeFilter('reference_price', 'Precio detal del proveedor', fn (Builder $query, string $operator, int $value) => $query->where('reference_price', $operator, $value))
                    ->visible($canSeeCosts),
                TernaryFilter::make('imported')->label('Ya en IComez')->placeholder('Todos')
                    ->trueLabel('Sí, ya está en IComez')->falseLabel('No, aún no se importa')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('supplier_offer_id'), false: fn (Builder $query) => $query->whereNull('supplier_offer_id')),
                TernaryFilter::make('is_visible')->label('Disponibilidad en el proveedor')->placeholder('Todos')
                    ->trueLabel('Lo sigue publicando')->falseLabel('Agotado (ya no lo publica)'),
                // Lo que quedó en cero para corregirlo rápido (D-67).
                Filter::make('zero_price')->label('Precio de venta en cero')->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('supplier_offer_id')
                        ->whereDoesntHave('offer.variant.product.defaultVariant', fn (Builder $variant) => $variant->where('price', '>', 0))),
                Filter::make('zero_cost')->label('Costo del proveedor en cero')->toggle()->visible($canSeeCosts)
                    ->query(fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->whereNull('unit_cost')->orWhere('unit_cost', '<=', 0))),
                Filter::make('reported_quantity')->label('Cantidad que reporta')
                    ->schema([TextInput::make('min_quantity')->label('Cantidad que reporta: mínimo')->numeric()->minValue(0)->placeholder('Ej.: 5')])
                    ->query(fn (Builder $query, array $data) => filled($data['min_quantity'] ?? null) ? $query->where('reported_quantity', '>=', (int) $data['min_quantity']) : $query)
                    ->indicateUsing(fn (array $data) => filled($data['min_quantity'] ?? null) ? 'Cantidad desde '.(int) $data['min_quantity'] : null),
            ])
            ->filtersFormColumns(2)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            // Marca la novedad de la fila como revisada sin tener que seleccionarla.
            ->recordActions([
                Action::make('reviewChange')->label('Revisado')->icon(Heroicon::OutlinedCheck)->color('gray')
                    ->iconButton()->tooltip('Marcar la novedad como revisada')
                    ->visible(fn (CatalogSourceItem $record) => $canManage() && $record->pendingChange() !== null)
                    ->action(function (CatalogSourceItem $record): void {
                        self::markReviewed([$record]);
                        Notification::make()->success()->title('Novedad revisada')->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('categorize')->label('Asignar categoría')->icon(Heroicon::OutlinedTag)->color('primary')
                    ->visible($canManage)
                    ->modalDescription('Los ya importados cambian de categoría; los que no, se importan en ella (sin precio ni publicar).')
                    ->schema([
                        Select::make('category_id')->label('Categoría de IComez')->required()->searchable()->options(fn () => self::categoryOptions()),
                        Toggle::make('remember')->label('Hacer lo mismo solo con lo nuevo de estas categorías del proveedor')->default(true)
                            ->helperText('Las próximas sincronizaciones importarán directo en esta categoría.')->live(),
                        Toggle::make('auto_publish')->label('Y publicarlo solo con el precio sugerido')->default(false)
                            ->visible(fn ($get) => (bool) $get('remember'))
                            ->helperText('Cuando tenga foto. Necesita la ganancia definida en la categoría.'),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $category = Category::query()->findOrFail($data['category_id']);
                        $items = $records->whereInstanceOf(CatalogSourceItem::class);

                        if ($items->count() > self::CATEGORIZE_NOW_LIMIT) {
                            self::categorizeInBackground($items, $category, (bool) ($data['remember'] ?? false), (bool) ($data['auto_publish'] ?? false));

                            return;
                        }

                        $result = self::categorize($records->whereInstanceOf(CatalogSourceItem::class), $category, (bool) ($data['remember'] ?? false), (bool) ($data['auto_publish'] ?? false));

                        if ($result !== null) {
                            Notification::make()->success()
                                ->title("{$result['imported']} importados y {$result['moved']} movidos a {$category->name}")
                                ->body($result['remembered'] === [] ? null : 'Lo nuevo de '.implode(', ', $result['remembered']).' llegará solo a esta categoría.')
                                ->send();
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('applySuggestedPrice')->label('Aplicar precio sugerido')->icon(Heroicon::OutlinedCalculator)->color('warning')
                    ->visible(fn () => auth()->user()?->can('prices.update') ?? false)
                    ->requiresConfirmation()
                    ->modalDescription('Pone el precio sugerido (costo + gastos + ganancia + IVA) a los productos importados elegidos. Queda en el historial de precios.')
                    ->action(fn (Collection $records) => self::applySuggestedPrices($records->whereInstanceOf(CatalogSourceItem::class)))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('markReviewed')->label('Marcar revisados')->icon(Heroicon::OutlinedCheckCircle)->color('gray')
                    ->visible($canManage)
                    ->action(function (Collection $records): void {
                        $count = self::markReviewed($records->whereInstanceOf(CatalogSourceItem::class));
                        Notification::make()->success()->title("{$count} novedades revisadas")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('export')->label('Exportar a Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->action(fn (Collection $records) => self::export($records->whereInstanceOf(CatalogSourceItem::class))),
            ])
            ->emptyStateHeading('Nada por aquí')
            ->emptyStateDescription('Toca otra tarjeta de arriba o sincroniza el catálogo.')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle);
    }

    /** @return array<int, string> */
    /**
     * Filtro de rango en pesos (mínimo y máximo). Acepta «50000», «50.000» o «$50.000».
     *
     * @param  Closure(Builder, string, int): Builder  $apply
     */
    private static function rangeFilter(string $name, string $label, Closure $apply): Filter
    {
        $amount = fn (mixed $value): ?int => ($digits = preg_replace('/\D/', '', (string) $value)) !== '' && $digits !== null ? (int) $digits : null;

        return Filter::make($name)->label($label)
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('from')->label($label.': desde')->prefix('$')->placeholder('Mínimo')->inputMode('numeric'),
                    TextInput::make('until')->label('hasta')->prefix('$')->placeholder('Máximo')->inputMode('numeric'),
                ]),
            ])
            ->columnSpan(1)
            ->query(function (Builder $query, array $data) use ($amount, $apply): Builder {
                if (($from = $amount($data['from'] ?? null)) !== null) {
                    $apply($query, '>=', $from);
                }

                if (($until = $amount($data['until'] ?? null)) !== null) {
                    $apply($query, '<=', $until);
                }

                return $query;
            })
            ->indicateUsing(function (array $data) use ($amount, $label): ?string {
                $from = $amount($data['from'] ?? null);
                $until = $amount($data['until'] ?? null);

                return match (true) {
                    $from !== null && $until !== null => $label.': '.Fields::cop($from).' a '.Fields::cop($until),
                    $from !== null => $label.': desde '.Fields::cop($from),
                    $until !== null => $label.': hasta '.Fields::cop($until),
                    default => null,
                };
            });
    }

    /** % de ganancia real del producto importado, o null si aún no tiene precio o costo. */
    private static function marginPercent(CatalogSourceItem $record): ?string
    {
        $product = $record->product();
        $price = $product?->defaultVariant?->price;
        $breakdown = $product !== null ? ProductsTable::breakdown($product) : null;

        if ($price === null || $price <= 0 || $breakdown === null) {
            return null;
        }

        return rtrim(rtrim($breakdown->analyze($price)['margin_percent'], '0'), '.').' %';
    }

    /**
     * Productos cuya última novedad sin revisar es de alguno de estos tipos.
     *
     * @param  Builder<CatalogSourceItem>  $query
     * @param  array<int, CatalogChangeType|string>  $types
     * @return Builder<CatalogSourceItem>
     */
    private static function whereNovelty(Builder $query, array $types): Builder
    {
        $query->withPendingChange(array_values(array_map(fn ($type) => $type instanceof CatalogChangeType ? $type : CatalogChangeType::from($type), $types)));

        return $query;
    }

    /**
     * Productos de estas categorías de IComez: los importados por la categoría del producto y
     * los que aún no, por la categoría enlazada a su categoría del proveedor.
     *
     * @param  list<int>  $categoryIds
     */
    private static function whereIcomezCategory(Builder $query, array $categoryIds): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->whereHas('offer.variant.product', fn (Builder $product) => $product->whereIn('category_id', $categoryIds))
            ->orWhere(fn (Builder $notImported) => $notImported
                ->whereNull('supplier_offer_id')
                ->whereExists(fn ($mapping) => $mapping->selectRaw('1')->from('catalog_source_categories')
                    ->whereColumn('catalog_source_categories.catalog_source_id', 'catalog_source_items.catalog_source_id')
                    ->whereColumn('catalog_source_categories.external_name', 'catalog_source_items.external_category')
                    ->whereIn('catalog_source_categories.category_id', $categoryIds))));
    }

    public static function categoryOptions(): array
    {
        return Category::query()->active()->with('parent')->get()
            ->mapWithKeys(fn (Category $category) => [$category->id => ($category->parent ? $category->parent->name.' › ' : '').$category->name])
            ->sort()
            ->all();
    }

    /** @param Collection<int, CatalogSourceItem> $items */
    /** Hay una sincronización o una organización por categorías en curso. */
    public static function isWorkingInBackground(): bool
    {
        $organizationId = auth()->user()?->organization_id;

        return ($organizationId !== null && CategorizeCatalogItemsJob::isRunning($organizationId))
            || CatalogSource::query()->pluck('id')->contains(fn (int $id) => SyncProgress::get($id) !== null);
    }

    private static function categorizeInBackground(Collection $items, Category $category, bool $remember, bool $autoPublish): void
    {
        $user = self::user();

        if (! $user->can('catalog_sync.manage')) {
            Notification::make()->danger()->title('No tienes permiso para organizar productos de proveedores.')->send();

            return;
        }

        CategorizeCatalogItemsJob::markRunning($user->organization_id);
        CategorizeCatalogItemsJob::dispatch($items->modelKeys(), $category->id, $user->id, $remember, $autoPublish);

        Notification::make()->success()
            ->title("Organizando {$items->count()} productos en {$category->name}")
            ->body('Se hace en segundo plano y tarda unos minutos. Puedes seguir trabajando: la pantalla se actualiza sola.')
            ->send();
    }

    /**
     * @param  iterable<CatalogSourceItem>  $items
     * @return ?array{imported: int, moved: int, remembered: list<string>}
     */
    private static function categorize(iterable $items, Category $category, bool $remember, bool $autoPublish = false): ?array
    {
        try {
            return app(CategorizeCatalogItems::class)->handle($items, $category, self::user(), $remember, $autoPublish);
        } catch (CatalogSyncException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return null;
        }
    }

    /** @param iterable<CatalogSourceItem> $items */
    private static function markReviewed(iterable $items): int
    {
        $count = 0;

        foreach ($items as $item) {
            $count += CatalogChange::query()->whereNull('reviewed_at')
                ->where('catalog_source_id', $item->catalog_source_id)->where('external_id', $item->external_id)
                ->update(['reviewed_at' => now(), 'reviewed_by' => auth()->id()]);
        }

        return $count;
    }

    /** @param \Illuminate\Support\Collection<int, CatalogSourceItem> $items */
    private static function applySuggestedPrices(\Illuminate\Support\Collection $items): void
    {
        $changed = 0;
        $failed = [];

        foreach ($items as $item) {
            $product = $item->product();

            if ($product === null) {
                continue;
            }

            try {
                $changed += app(ApplySuggestedPrice::class)->handle($product, self::user());
            } catch (CatalogRuleException $exception) {
                $failed[] = "{$product->code}: {$exception->getMessage()}";
            }
        }

        self::markReviewed($items);

        Notification::make()
            ->status($failed === [] ? 'success' : 'warning')
            ->title("Precio sugerido aplicado a {$changed} productos")
            ->body($failed === [] ? null : 'No se pudo en: '.implode(' · ', array_slice($failed, 0, 5)).(count($failed) > 5 ? ' …' : ''))
            ->when($failed !== [], fn (Notification $notification) => $notification->persistent())
            ->send();
    }

    /** @param iterable<CatalogSourceItem> $records */
    public static function export(iterable $records): StreamedResponse
    {
        $canSeeCosts = auth()->user()?->can('offers.view_costs') ?? false;
        $headers = ['Referencia', 'Producto del proveedor', 'Categoría del proveedor', 'Presentación', 'En el proveedor', 'Código IComez', 'Categoría IComez', 'Novedad', 'Precio de venta'];

        if ($canSeeCosts) {
            array_push($headers, 'Costo sin IVA', 'Costo anterior', 'Precio sugerido');
        }

        $rows = (function () use ($records, $canSeeCosts) {
            foreach ($records as $record) {
                $product = $record->product();
                $change = $record->pendingChange();
                $row = [
                    $record->external_id, $record->name, $record->external_category, $record->pack_info,
                    $record->is_visible ? 'Disponible' : 'Agotado', $product?->code, $product?->category->name ?? null,
                    $change?->type->getLabel(), $product?->defaultVariant?->price,
                ];

                if ($canSeeCosts) {
                    array_push($row, $record->unit_cost, $change?->old_cost, $product !== null ? ProductsTable::breakdown($product)?->minimumPrice : null);
                }

                yield $row;
            }
        })();

        return Spreadsheet::download('catalogo-proveedor', $headers, $rows);
    }

    private static function isBelowMinimum(CatalogSourceItem $record): bool
    {
        $product = $record->product();
        $price = $product?->defaultVariant?->price;

        return $product !== null && $price !== null && (ProductsTable::breakdown($product)?->isBelowMinimum($price) ?? false);
    }

    private static function signed(?string $percent): string
    {
        return $percent === null ? '—' : (str_starts_with($percent, '-') ? $percent : '+'.$percent);
    }

    private static function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCatalogSourceItems::route('/'),
        ];
    }
}
