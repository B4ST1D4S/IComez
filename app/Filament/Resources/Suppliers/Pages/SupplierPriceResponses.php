<?php

namespace App\Filament\Resources\Suppliers\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Suppliers\SupplierPriceActions;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Support\Fields;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lo que el proveedor registró en su enlace de precios (D-60): costo, precio sugerido al
 * público, disponible, cantidad y cuándo. Abre en «Registró sin costo»: lo que respondió
 * pero dejó el costo vacío, para volver a pedírselo.
 */
class SupplierPriceResponses extends ManageRelatedRecords
{
    protected static string $resource = SupplierResource::class;

    protected static string $relationship = 'offers';

    protected static ?string $navigationLabel = 'Lo que registró';

    public static function canAccess(array $parameters = []): bool
    {
        return (auth()->user()?->can('offers.view_costs') ?? false) && parent::canAccess($parameters);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Lo que registró '.$this->supplier()->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Datos que el proveedor escribió en su enlace de precios. Toca una pestaña para ver solo eso.';
    }

    public function getBreadcrumb(): string
    {
        return 'Lo que registró';
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $count = fn (callable $scope): int => $scope($this->supplier()->offers()->where('is_active', true)->getQuery())->count();
        $withoutCost = fn (Builder $query) => $query->whereNotNull('supplier_updated_at')->where('cost_pending', true);
        $answered = fn (Builder $query) => $query->whereNotNull('supplier_updated_at');
        $waiting = fn (Builder $query) => $query->whereNull('supplier_updated_at')->where('cost_pending', true);

        return [
            'without_cost' => Tab::make('Registró sin costo')->icon(Heroicon::OutlinedExclamationTriangle)
                ->modifyQueryUsing($withoutCost)->badge($count($withoutCost))->badgeColor('danger'),
            'answered' => Tab::make('Todo lo que registró')->icon(Heroicon::OutlinedPencilSquare)
                ->modifyQueryUsing($answered)->badge($count($answered))->badgeColor('primary'),
            'waiting' => Tab::make('Aún no responde')->icon(Heroicon::OutlinedClock)
                ->modifyQueryUsing($waiting)->badge($count($waiting))->badgeColor('warning'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'without_cost';
    }

    protected function getHeaderActions(): array
    {
        return [
            SupplierPriceActions::requestPrices(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('is_active', true)->with(['variant.product.images', 'variant.product.defaultVariant.offers.catalogSourceItem']))
            ->defaultSort('supplier_updated_at', 'desc')
            ->recordTitleAttribute('code')
            ->columns([
                ViewColumn::make('thumbnail')->label('')->view('filament.columns.image-preview')
                    ->state(fn (SupplierOffer $record) => $record->variant->product->thumbnailUrl()),
                TextColumn::make('product')->label('Producto')->weight('semibold')->wrap()->lineClamp(2)
                    ->state(fn (SupplierOffer $record) => $record->variant->displayName())
                    ->description(fn (SupplierOffer $record) => collect([
                        $record->variant->product->code,
                        $record->supplier_reference ? 'Ref. '.$record->supplier_reference : null,
                    ])->filter()->join(' · '))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $inner) => $inner
                        ->where('supplier_reference', 'ilike', "%{$search}%")
                        ->orWhere('supplier_product_name', 'ilike', "%{$search}%")
                        ->orWhereHas('variant.product', fn (Builder $product) => $product->where('name', 'ilike', "%{$search}%")->orWhere('code', 'ilike', "%{$search}%")->orWhere('reference', 'ilike', "%{$search}%")))),
                TextColumn::make('cost')->label('Costo')->alignEnd()->sortable()
                    ->state(fn (SupplierOffer $record) => $record->cost_pending ? null : Fields::cop($record->cost))
                    ->placeholder('Sin costo')
                    ->color(fn (SupplierOffer $record) => $record->cost_pending ? 'danger' : null)
                    ->weight(fn (SupplierOffer $record) => $record->cost_pending ? 'bold' : null),
                TextColumn::make('reference_price')->label('Precio al público que sugiere')->alignEnd()->sortable()
                    ->formatStateUsing(fn (?int $state) => $state !== null ? Fields::cop($state) : null)->placeholder('—'),
                IconColumn::make('supplier_available')->label('Disponible')->alignCenter()
                    ->state(fn (SupplierOffer $record) => $record->supplier_available !== false)
                    ->boolean(),
                TextColumn::make('reported_quantity')->label('Cantidad')->numeric()->alignEnd()->placeholder('—'),
                TextColumn::make('supplier_updated_at')->label('Lo registró')->since()->sortable()
                    ->dateTimeTooltip('d/m/Y h:i a')->placeholder('Todavía no'),
            ])
            ->recordActions([
                Action::make('openProduct')->label('Ver producto')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->iconButton()
                    ->tooltip('Abrir la ficha del producto para poner el costo o revisarlo')
                    ->url(fn (SupplierOffer $record) => ProductResource::getUrl('edit', ['record' => $record->variant->product_id])),
            ])
            ->emptyStateHeading('Nada por aquí')
            ->emptyStateDescription('Cuando el proveedor guarde datos en su enlace de precios aparecen en esta lista.')
            ->paginated([25, 50, 100]);
    }

    private function supplier(): Supplier
    {
        $record = $this->getRecord();

        if (! $record instanceof Supplier) {
            throw new \LogicException('Registro inesperado.');
        }

        return $record;
    }
}
