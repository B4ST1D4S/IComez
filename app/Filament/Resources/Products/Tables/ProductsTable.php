<?php

namespace App\Filament\Resources\Products\Tables;

use App\Domain\Analytics\Period;
use App\Domain\Catalog\Actions\ToggleProductSoldOut;
use App\Domain\Catalog\ProductPromotions;
use App\Domain\Pricing\InvalidPricingException;
use App\Domain\Pricing\PriceBreakdown;
use App\Domain\Pricing\VariantPricing;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductBulkActions;
use App\Filament\Resources\Products\ProductStatusActions;
use App\Filament\Resources\Suppliers\SupplierPriceActions;
use App\Filament\Support\Fields;
use App\Models\Product;
use App\Models\Supplier;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lista de productos. Los datos relacionados van agrupados en la misma celda (valor
 * principal arriba, detalle debajo) para que la tabla quepa en la pantalla sin perder
 * información (ADR-012). Los costos solo se ven con el permiso offers.view_costs.
 */
class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category.parent', 'brand', 'images', 'organization', 'defaultVariant.offers.supplier', 'defaultVariant.offers.catalogSourceItem', 'variants.offers']))
            ->defaultSort('updated_at', 'desc')
            ->striped()
            ->columns([
                ViewColumn::make('thumbnail')->label('')->view('filament.columns.image-preview')
                    ->state(fn (Product $record) => $record->thumbnailUrl()),
                ...ProductQuickEdit::columns(),
                TextColumn::make('name')->hidden(fn ($livewire) => ProductQuickEdit::isOn($livewire))->label('Producto')->searchable(['name', 'code', 'reference'])->sortable()->weight(FontWeight::SemiBold)->wrap()->lineClamp(2)
                    ->extraCellAttributes(['style' => 'min-width:13rem;max-width:22rem'])
                    ->description(fn (Product $record) => $record->code.($record->reference ? ' · Ref. '.$record->reference : '').($record->category ? ' · '.$record->category->name : '')),
                ...array_map(fn (TextColumn $column) => $column->hidden(fn ($livewire) => ProductQuickEdit::isOn($livewire)), self::pricingColumns()),
                // Publicado pero sin nada que vender (el proveedor lo agotó): se muestra «Agotado» como en la tienda (D-58).
                TextColumn::make('status')->label('Estado')->badge()->sortable()
                    ->formatStateUsing(fn (Product $record) => self::looksSoldOut($record) ? ProductStatus::OutOfStock->getLabel() : $record->status->getLabel())
                    ->color(fn (Product $record) => self::looksSoldOut($record) ? ProductStatus::OutOfStock->getColor() : $record->status->getColor())
                    ->tooltip(fn (Product $record) => $record->status === ProductStatus::Published && self::looksSoldOut($record) ? 'Publicado, pero el proveedor lo reporta agotado. Puedes quitarlo desde la ficha con «Quitar agotado».' : null),
                TextColumn::make('store_rank')->label('Puesto')->sortable()->alignCenter()->badge()->color('primary')
                    ->formatStateUsing(fn (?int $state) => $state !== null ? 'Nº '.$state : null)->placeholder('—')
                    ->tooltip('Puesto en la tienda (botón «Primero en la tienda»). Vacío = orden de siempre.')->toggleable(),
                TextColumn::make('brand.name')->label('Marca')->sortable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_featured')->label('Destacado')->boolean()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Actualizado')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(ProductStatus::class)->multiple(),
                SelectFilter::make('category_id')->label('Categoría')->relationship('category', 'name')->searchable()->preload(),
                SelectFilter::make('supplier')->label('Proveedor')
                    ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, $supplierId) => $q->whereHas('offers', fn (Builder $offers) => $offers->where('supplier_offers.supplier_id', $supplierId)),
                    ))
                    ->visible(fn () => auth()->user()?->can('offers.view_costs')),
                // Junto con «Proveedor»: lo que falta pedirle a ese proveedor («Pedir costos al proveedor»).
                Filter::make('cost_pending')->label('Costo pendiente (el proveedor no lo ha registrado)')
                    ->query(fn (Builder $query) => $query
                        ->whereHas('offers', fn (Builder $offers) => $offers->where('supplier_offers.is_active', true)->where('supplier_offers.cost_pending', true))
                        ->whereDoesntHave('offers', fn (Builder $offers) => $offers->where('supplier_offers.is_active', true)->where('supplier_offers.cost_pending', false)))
                    ->visible(fn () => auth()->user()?->can('offers.view_costs')),
                Filter::make('pending_margin')->label('Margen pendiente (sin margen propio ni de su categoría)')
                    ->query(fn (Builder $query) => $query
                        ->whereNull('margin_percent')
                        ->whereNull('margin_amount')
                        ->where(fn (Builder $q) => $q->whereNull('category_id')->orWhereHas('category', fn (Builder $category) => $category
                            ->whereNull('margin_percent')
                            ->where(fn (Builder $parent) => $parent->whereNull('parent_id')->orWhereHas('parent', fn (Builder $p) => $p->whereNull('margin_percent')))))),
                Filter::make('price_range')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('from')->label('Precio desde')->numeric()->minValue(0)->prefix('$'),
                            TextInput::make('until')->label('Precio hasta')->numeric()->minValue(0)->prefix('$'),
                        ]),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when(filled($data['from'] ?? null) || filled($data['until'] ?? null), fn (Builder $q) => $q->whereHas('defaultVariant', fn (Builder $variant) => $variant
                            ->when(filled($data['from'] ?? null), fn (Builder $v) => $v->where('price', '>=', (int) $data['from']))
                            ->when(filled($data['until'] ?? null), fn (Builder $v) => $v->where('price', '<=', (int) $data['until'])))))
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if (filled($data['from'] ?? null)) {
                            $indicators[] = Indicator::make('Precio desde '.Fields::cop((int) $data['from']))->removeField('from');
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators[] = Indicator::make('Precio hasta '.Fields::cop((int) $data['until']))->removeField('until');
                        }

                        return $indicators;
                    }),
                Filter::make('on_promotion')->label('En promoción')
                    ->query(fn (Builder $query) => $query->whereHas('variants', fn (Builder $variant) => $variant->whereNotNull('promotion_percent'))),
                TernaryFilter::make('is_featured')->label('Destacado'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip('Editar'),
            ])
            ->toolbarActions([
                ProductStatusActions::applySuggestedPrice(),
                ProductStatusActions::publishWithSuggestedPrice(),
                BulkActionGroup::make([...ProductStatusActions::bulkSoldOut(), ...ProductStatusActions::bulk()])->label('Cambiar estado'),
                ProductQuickEdit::bulkEdit(),
                ProductBulkActions::promote(),
                ProductBulkActions::removePromotion(),
                ProductBulkActions::marginTiers(),
                ProductBulkActions::changeCategory(),
                ProductBulkActions::merge(),
                ProductBulkActions::exportSelected(),
                SupplierPriceActions::requestPricesForProducts(),
            ])
            ->emptyStateHeading('Aún no hay productos')
            ->emptyStateDescription('Usa «Nuevo producto» para la carga rápida: foto, nombre, proveedor y costo.');
    }

    /**
     * Columnas de precio agrupadas: Costo, Ganancia, Precio y Margen. Quien no ve costos
     * solo ve el precio publicado.
     *
     * @return list<TextColumn>
     */
    private static function pricingColumns(): array
    {
        $canSeeCosts = fn () => auth()->user()?->can('offers.view_costs') ?? false;
        $offer = fn (Product $record) => $record->defaultVariant?->costOffer();
        $percent = fn (?string $value) => $value === null ? null : rtrim(rtrim($value, '0'), '.').' %';

        return [
            TextColumn::make('purchase_cost')->label('Costo')->alignEnd()->visible($canSeeCosts)
                ->sortable(query: fn (Builder $query, string $direction) => self::orderBy($query, self::costOfferColumn('so.cost'), $direction))
                ->state(fn (Product $record) => $offer($record)?->cost)
                ->formatStateUsing(fn ($state) => Fields::cop($state))->placeholder('—')
                ->description(function (Product $record) use ($offer, $percent): ?string {
                    $current = $offer($record);
                    $breakdown = self::breakdown($record);

                    if ($current === null) {
                        return null;
                    }

                    $expenses = $breakdown !== null ? $breakdown->fixedCosts - $current->cost : null;

                    return 'IVA '.$percent((string) $current->cost_tax_rate).($expenses ? ' · gastos '.Fields::cop($expenses) : '');
                })
                ->tooltip(fn (Product $record) => $offer($record)?->supplier->name),
            TextColumn::make('profit_rule')->label('Ganancia')->alignEnd()->visible($canSeeCosts)
                ->sortable(query: fn (Builder $query, string $direction) => self::orderBy($query, self::MARGIN_PERCENT_SQL, $direction))
                ->state(fn (Product $record) => $record->margin_amount !== null ? Fields::cop($record->margin_amount).' fijos' : $percent($record->resolvedMarginPercent()))
                ->placeholder('Sin definir')
                ->color(fn (Product $record) => $record->hasMarginDefined() ? null : 'warning')
                ->description(function (Product $record): ?string {
                    $breakdown = self::breakdown($record);

                    return $breakdown === null ? null : Fields::cop($breakdown->analyze($breakdown->minimumPrice)['profit']).' por unidad';
                }),
            TextColumn::make('defaultVariant.price')->label('Precio')->alignEnd()->weight(FontWeight::Bold)
                ->sortable(query: fn (Builder $query, string $direction) => self::orderBy($query, self::PRICE_SQL, $direction))
                ->formatStateUsing(fn ($state) => Fields::cop($state))->placeholder('Sin precio')
                ->color(fn (Product $record) => match (true) {
                    $record->defaultVariant?->hasActivePromotion() ?? false => 'danger',
                    $canSeeCosts() && $record->defaultVariant?->price !== null && self::breakdown($record)?->isBelowMinimum($record->defaultVariant->price) => 'danger',
                    default => null,
                })
                ->description(function (Product $record) use ($canSeeCosts, $offer): ?string {
                    $promotion = self::promotionLabel($record);

                    if (! $canSeeCosts()) {
                        return $promotion;
                    }

                    $suggested = self::breakdown($record)?->minimumPrice;
                    // Precio al público que sugiere el proveedor (Treinta «Detal»): referencia interna.
                    $supplierRetail = $offer($record)?->reference_price;

                    return collect([
                        $promotion,
                        $suggested === null || $suggested === $record->defaultVariant?->price ? null : 'sugerido '.Fields::cop($suggested),
                        $supplierRetail ? 'detal proveedor '.Fields::cop($supplierRetail) : null,
                    ])->filter()->implode(' · ') ?: null;
                }),
            TextColumn::make('real_margin')->label('Margen')->alignCenter()->badge()->visible($canSeeCosts)
                ->sortable(query: fn (Builder $query, string $direction) => self::orderBy($query, '('.self::PRICE_SQL.' - '.self::costOfferColumn('so.cost').')::numeric / nullif('.self::PRICE_SQL.', 0)', $direction))
                ->state(function (Product $record): ?string {
                    $price = $record->defaultVariant?->price;
                    $breakdown = self::breakdown($record);

                    return $price !== null && $breakdown !== null ? rtrim(rtrim($breakdown->analyze($price)['margin_percent'], '0'), '.').' %' : null;
                })
                ->color(fn (?string $state) => match (true) {
                    $state === null => 'gray',
                    str_starts_with($state, '-') => 'danger',
                    (float) $state === 0.0 => 'warning',
                    default => 'success',
                })
                ->placeholder('—'),
            TextColumn::make('supplier_name')->label('Proveedor')->toggleable(isToggledHiddenByDefault: true)->visible($canSeeCosts)
                ->sortable(query: fn (Builder $query, string $direction) => self::orderBy($query, self::costOfferColumn('sup.name'), $direction))
                ->state(fn (Product $record) => $offer($record)?->supplier->name)->placeholder('—'),
        ];
    }

    /** Precio de la variante predeterminada (para ordenar). */
    private const PRICE_SQL = '(select pv.price from product_variants pv where pv.product_id = products.id and pv.is_default = true limit 1)';

    /** Ganancia % propia, de la categoría o de su categoría padre (para ordenar). */
    private const MARGIN_PERCENT_SQL = 'coalesce(products.margin_percent, (select coalesce(c.margin_percent, cp.margin_percent) from categories c left join categories cp on cp.id = c.parent_id where c.id = products.category_id))';

    /**
     * Columna de la oferta de costo de la variante predeterminada, igual que costOffer():
     * primero las que permiten vender; luego la más barata, la prioridad del proveedor y la preferida.
     */
    private static function costOfferColumn(string $column): string
    {
        return "(select {$column} from supplier_offers so join product_variants pv on pv.id = so.product_variant_id join suppliers sup on sup.id = so.supplier_id"
            .' where pv.product_id = products.id and pv.is_default = true and so.is_active = true'
            ." order by (so.availability_status in ('reported_available', 'confirmed', 'pending_confirmation')) desc,"
            .' so.cost_pending asc, so.cost asc, sup.priority asc nulls last, (so.id = pv.preferred_offer_id) desc nulls last limit 1)';
    }

    /** Ordena por una expresión SQL fija; los vacíos siempre al final. */
    private static function orderBy(Builder $query, string $expression, string $direction): Builder
    {
        return $query->orderByRaw($expression.' '.($direction === 'desc' ? 'desc' : 'asc').' nulls last');
    }

    /** «-20 % · antes $9.300 · hasta 31 dic» o «-20 % desde 24 dic» si está programada. */
    private static function promotionLabel(Product $record): ?string
    {
        $variant = $record->defaultVariant;

        if ($variant?->promotion_percent === null) {
            return null;
        }

        $percent = '-'.ProductPromotions::percentLabel((string) $variant->promotion_percent);

        if (! $variant->hasActivePromotion()) {
            return $percent.' desde '.$variant->promotion_starts_at?->timezone(Period::TIMEZONE)->translatedFormat('j M, g:i a');
        }

        return $percent.' · antes '.Fields::cop($variant->promotion_regular_price)
            .($variant->promotion_ends_at ? ' · hasta '.$variant->promotion_ends_at->timezone(Period::TIMEZONE)->translatedFormat('j M') : '');
    }

    /** @var \WeakMap<Product, array{0: ?PriceBreakdown}>|null Memoria por fila cargada (no por id: no se reutiliza entre peticiones). */
    private static ?\WeakMap $breakdowns = null;

    /** Desglose de la variante predeterminada (se calcula una vez por fila). */
    public static function breakdown(Product $record): ?PriceBreakdown
    {
        self::$breakdowns ??= new \WeakMap;

        if (! self::$breakdowns->offsetExists($record)) {
            $variant = $record->defaultVariant;
            $variant?->setRelation('product', $record);

            try {
                self::$breakdowns[$record] = [$variant === null ? null : app(VariantPricing::class)->breakdown($variant)];
            } catch (InvalidPricingException) {
                self::$breakdowns[$record] = [null];
            }
        }

        return self::$breakdowns[$record][0];
    }

    /** Agotado por estado o porque ninguna variante se puede vender (mismo criterio que la tienda). */
    private static function looksSoldOut(Product $record): bool
    {
        return app(ToggleProductSoldOut::class)->isSoldOut($record);
    }
}
