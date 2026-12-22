<?php

namespace App\Filament\Resources\CatalogChanges;

use App\Domain\Catalog\Actions\ApplySuggestedPrice;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\CatalogChangeType;
use App\Filament\Resources\CatalogChanges\Pages\ListCatalogChanges;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Support\Fields;
use App\Models\CatalogChange;
use App\Models\CatalogSource;
use App\Models\CatalogSyncRun;
use App\Models\User;
use App\Support\Spreadsheet;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Novedades de la sincronización de catálogos (ADR-016): qué producto cambió, cómo y
 * qué hacer. Muestra el precio actual frente al nuevo precio sugerido para detectar al
 * instante lo que quedó vendiéndose por debajo del mínimo. Revisión, precios y
 * exportación en lote.
 */
class CatalogChangeResource extends Resource
{
    protected static ?string $model = CatalogChange::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Abastecimiento';

    protected static ?string $modelLabel = 'novedad del catálogo';

    protected static ?string $pluralModelLabel = 'novedades del catálogo';

    protected static ?string $navigationLabel = 'Novedades del catálogo';

    protected static ?string $slug = 'novedades-catalogo';

    protected static ?int $navigationSort = 3;

    /** Historial completo; el trabajo diario se hace en «Sincronización de catálogos». */
    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationBadge(): ?string
    {
        $count = CatalogChange::query()->unreviewed()->where('type', '!=', CatalogChangeType::Discovered->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Novedades sin revisar';
    }

    public static function table(Table $table): Table
    {
        $canSeeCosts = fn (): bool => auth()->user()?->can('offers.view_costs') ?? false;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product.images', 'product.defaultVariant.offers', 'product.organization', 'product.category.parent', 'source.supplier', 'run.user']))
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->columns([
                ViewColumn::make('image')->label('')->view('filament.columns.image-preview')
                    ->state(fn (CatalogChange $record) => $record->product?->thumbnailUrl()),
                TextColumn::make('external_name')->label('Producto')->searchable(['external_name', 'external_id'])
                    ->weight(FontWeight::SemiBold)->wrap()->lineClamp(2)
                    ->extraCellAttributes(['style' => 'min-width:13rem;max-width:22rem'])
                    ->description(fn (CatalogChange $record) => collect([$record->product?->code, $record->product?->category->name ?? ($record->product ? 'Sin categoría' : $record->external_category)])->filter()->implode(' · '))
                    ->url(fn (CatalogChange $record) => $record->product ? ProductResource::getUrl('edit', ['record' => $record->product]) : null),
                TextColumn::make('type')->label('Novedad')->badge()->sortable()->tooltip(fn (CatalogChange $record) => $record->type->hint()),
                TextColumn::make('cost_change')->label('Costo')->alignEnd()->visible($canSeeCosts)
                    ->state(fn (CatalogChange $record) => $record->new_cost === null ? null : Fields::cop($record->new_cost))
                    ->description(fn (CatalogChange $record) => $record->old_cost === null ? null : 'antes '.Fields::cop($record->old_cost).' ('.self::signed($record->costChangePercent()).' %)')
                    ->color(fn (CatalogChange $record) => match ($record->type) {
                        CatalogChangeType::CostUp => 'danger', CatalogChangeType::CostDown => 'success', default => null,
                    })
                    ->placeholder('—'),
                TextColumn::make('product.defaultVariant.price')->label('Precio de venta')->alignEnd()->weight(FontWeight::Bold)
                    ->formatStateUsing(fn ($state) => Fields::cop($state))->placeholder('Sin precio')
                    ->color(fn (CatalogChange $record) => $canSeeCosts() && self::isBelowMinimum($record) ? 'danger' : null)
                    ->description(function (CatalogChange $record) use ($canSeeCosts): ?string {
                        if (! $canSeeCosts() || $record->product === null) {
                            return null;
                        }

                        $suggested = ProductsTable::breakdown($record->product)?->minimumPrice;

                        return match (true) {
                            $suggested === null => null,
                            self::isBelowMinimum($record) => '⚠ bajo el mínimo · sugerido '.Fields::cop($suggested),
                            $suggested !== $record->product->defaultVariant?->price => 'sugerido '.Fields::cop($suggested),
                            default => null,
                        };
                    }),
                TextColumn::make('product.status')->label('Estado')->badge()->toggleable(),
                TextColumn::make('source.supplier.name')->label('Proveedor')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Detectado')->since()->sortable()
                    ->description(fn (CatalogChange $record) => $record->run?->user->name ?? 'Automática')
                    ->tooltip(fn (CatalogChange $record) => $record->created_at->timezone('America/Bogota')->format('d/m/Y g:i a')),
                IconColumn::make('reviewed_at')->label('Revisada')->boolean()->alignCenter()
                    ->state(fn (CatalogChange $record) => $record->reviewed_at !== null),
            ])
            ->filters([
                SelectFilter::make('type')->label('Novedad')->options(CatalogChangeType::class)->multiple(),
                SelectFilter::make('catalog_source_id')->label('Catálogo')
                    ->options(fn () => CatalogSource::query()->with('supplier')->get()->mapWithKeys(fn (CatalogSource $source) => [$source->id => $source->supplier->name])),
                SelectFilter::make('run')->label('Sincronización')->attribute('catalog_sync_run_id')
                    ->options(fn () => CatalogSyncRun::query()->latest('started_at')->limit(30)->get()
                        ->mapWithKeys(fn (CatalogSyncRun $run) => [$run->id => $run->started_at->timezone('America/Bogota')->format('d/m g:i a').' · '.($run->user->name ?? 'automática')])),
                Filter::make('without_category')->label('Productos sin categoría')
                    ->query(fn (Builder $query) => $query->whereHas('product', fn (Builder $product) => $product->whereNull('category_id'))),
                Filter::make('created_at')->label('Fecha')
                    ->schema([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('until')->label('Hasta'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->where('created_at', '<', now()->parse($date)->addDay()))),
            ])
            ->recordActions([
                Action::make('review')->label('Revisada')->icon(Heroicon::OutlinedCheck)->color('gray')->iconButton()->tooltip('Marcar como revisada')
                    ->visible(fn (CatalogChange $record) => $record->reviewed_at === null)
                    ->action(fn (CatalogChange $record) => self::markReviewed(new Collection([$record]))),
            ])
            ->toolbarActions([
                BulkAction::make('markReviewed')->label('Marcar revisadas')->icon(Heroicon::OutlinedCheckCircle)
                    ->action(function (Collection $records): void {
                        $count = self::markReviewed($records->whereInstanceOf(CatalogChange::class));
                        Notification::make()->success()->title("{$count} novedades marcadas como revisadas")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('applySuggestedPrice')->label('Aplicar precio sugerido')->icon(Heroicon::OutlinedCalculator)->color('warning')
                    ->visible(fn () => auth()->user()?->can('prices.update') ?? false)
                    ->requiresConfirmation()
                    ->modalDescription('Pone el precio sugerido (costo nuevo + gastos + ganancia + IVA) a los productos elegidos y marca las novedades como revisadas. Queda en el historial de precios.')
                    ->action(fn (Collection $records) => self::applySuggestedPrices($records->whereInstanceOf(CatalogChange::class)))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('export')->label('Exportar a Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->action(fn (Collection $records) => self::export($records->whereInstanceOf(CatalogChange::class))),
            ])
            ->emptyStateHeading('Sin novedades')
            ->emptyStateDescription('Cuando una sincronización encuentre productos nuevos, cambios de costo o agotados, aparecerán aquí.')
            ->emptyStateIcon(Heroicon::OutlinedBellSlash);
    }

    /** @param Collection<int, CatalogChange> $records */
    public static function markReviewed(Collection $records): int
    {
        $ids = $records->whereNull('reviewed_at')->modelKeys();

        return CatalogChange::query()->whereKey($ids)->update(['reviewed_at' => now(), 'reviewed_by' => auth()->id()]);
    }

    /**
     * Exporta las novedades. Los costos solo salen si quien exporta puede verlos.
     *
     * @param  iterable<CatalogChange>  $records
     */
    public static function export(iterable $records): StreamedResponse
    {
        $canSeeCosts = auth()->user()?->can('offers.view_costs') ?? false;
        $headers = ['Fecha', 'Novedad', 'Código', 'Producto', 'Categoría IComez', 'Categoría proveedor', 'Referencia proveedor', 'Estado', 'Precio de venta'];

        if ($canSeeCosts) {
            array_push($headers, 'Costo anterior', 'Costo nuevo', 'Variación %', 'Precio sugerido');
        }

        $headers[] = 'Revisada';

        $rows = (function () use ($records, $canSeeCosts) {
            foreach ($records as $record) {
                $product = $record->product;
                $row = [
                    $record->created_at->timezone('America/Bogota')->format('Y-m-d H:i'),
                    $record->type->getLabel(),
                    $product?->code,
                    $product->name ?? $record->external_name,
                    $product?->category->name,
                    $record->external_category,
                    $record->external_id,
                    $product?->status->getLabel(),
                    $product?->defaultVariant?->price,
                ];

                if ($canSeeCosts) {
                    array_push($row, $record->old_cost, $record->new_cost, $record->costChangePercent(), $product ? ProductsTable::breakdown($product)?->minimumPrice : null);
                }

                $row[] = $record->reviewed_at !== null ? 'Sí' : 'No';

                yield $row;
            }
        })();

        return Spreadsheet::download('novedades-catalogo', $headers, $rows);
    }

    /** @param Collection<int, CatalogChange> $records */
    private static function applySuggestedPrices(Collection $records): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $changed = 0;
        $failed = [];

        foreach ($records->pluck('product')->filter()->unique('id') as $product) {
            try {
                $changed += app(ApplySuggestedPrice::class)->handle($product, $user);
            } catch (CatalogRuleException $exception) {
                $failed[] = "{$product->code}: {$exception->getMessage()}";
            }
        }

        self::markReviewed($records);

        Notification::make()
            ->status($failed === [] ? 'success' : 'warning')
            ->title("Precio sugerido aplicado a {$changed} variantes")
            ->body($failed === [] ? null : 'No se pudo en: '.implode(' · ', array_slice($failed, 0, 5)).(count($failed) > 5 ? ' …' : ''))
            ->when($failed !== [], fn (Notification $notification) => $notification->persistent())
            ->send();
    }

    private static function isBelowMinimum(CatalogChange $record): bool
    {
        $price = $record->product?->defaultVariant?->price;

        return $price !== null && (ProductsTable::breakdown($record->product)?->isBelowMinimum($price) ?? false);
    }

    private static function signed(?string $percent): string
    {
        return $percent === null ? '—' : (str_starts_with($percent, '-') ? $percent : '+'.$percent);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCatalogChanges::route('/'),
        ];
    }
}
