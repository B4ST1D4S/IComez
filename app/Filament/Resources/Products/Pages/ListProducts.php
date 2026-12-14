<?php

namespace App\Filament\Resources\Products\Pages;

use App\Enums\ProductStatus;
use App\Filament\Resources\Products\ProductBulkActions;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    /** Edición rápida: nombre, categoría, ganancia, precio y destacado se editan en la fila. */
    #[Url(as: 'edicion')]
    public bool $quickEdit = false;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('quickEdit')
                ->label(fn () => $this->quickEdit ? 'Terminar edición' : 'Edición rápida')
                ->icon(fn () => $this->quickEdit ? Heroicon::OutlinedCheck : Heroicon::OutlinedPencilSquare)
                ->color(fn () => $this->quickEdit ? 'success' : 'gray')
                ->visible(fn () => auth()->user()?->can('products.update') ?? false)
                ->action(fn () => $this->quickEdit = ! $this->quickEdit),
            ActionGroup::make([
                Action::make('exportAll')->label('Exportar pestaña a Excel')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn () => ProductBulkActions::export(($this->getFilteredTableQuery()?->with(['category', 'brand', 'organization', 'defaultVariant.offers.supplier'])->limit(10000)->get() ?? new Collection)->whereInstanceOf(Product::class))),
                ProductBulkActions::importFromSpreadsheet(),
            ])->label('Excel')->icon(Heroicon::OutlinedTableCells)->button()->color('gray'),
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (\Closure $query) => Product::query()->where($query)->count() ?: null;
        $withoutCategory = fn (Builder $query) => $query->whereNull('category_id');
        $imported = fn (Builder $query) => $query->where('status', ProductStatus::Imported->value);
        $withoutPrice = fn (Builder $query) => $query->whereDoesntHave('defaultVariant', fn (Builder $variant) => $variant->whereNotNull('price'));
        // Importados sin costo: esperan a que el proveedor lo registre («Pedir costos al proveedor»).
        $costPending = fn (Builder $query) => $query->whereHas('defaultVariant.offers', fn (Builder $offer) => $offer->where('is_active', true)->where('cost_pending', true))
            ->whereDoesntHave('defaultVariant.offers', fn (Builder $offer) => $offer->where('is_active', true)->where('cost_pending', false));

        // Productos con la misma referencia (D-35): selecciónalos y usa «Unir productos repetidos».
        $duplicates = fn (Builder $query) => $query->whereNull('merged_into_id')->whereNotIn('status', [ProductStatus::Archived->value, ProductStatus::Rejected->value])->whereRaw('lower(products.reference) in ('.Product::DUPLICATE_REFERENCES_SQL.')');

        return [
            'all' => Tab::make('Todos'),
            'published' => Tab::make('Publicados')->modifyQueryUsing(fn (Builder $query) => $query->where('status', ProductStatus::Published->value)),
            'imported' => Tab::make('Importados por revisar')->modifyQueryUsing($imported)->badge($count($imported)),
            'without_category' => Tab::make('Sin categoría')->modifyQueryUsing($withoutCategory)->badge($count($withoutCategory))->badgeColor('warning'),
            'without_price' => Tab::make('Sin precio')->modifyQueryUsing($withoutPrice)->badge($count($withoutPrice))->badgeColor('danger'),
            'cost_pending' => Tab::make('Costo pendiente')->modifyQueryUsing($costPending)->badge($count($costPending))->badgeColor('warning'),
            'duplicates' => Tab::make('Repetidos')->icon(Heroicon::OutlinedSquare2Stack)
                ->modifyQueryUsing(fn (Builder $query) => $duplicates($query)->reorder()->orderByRaw('lower(products.reference)')->orderBy('products.id'))
                ->badge($count($duplicates))->badgeColor('warning'),
        ];
    }
}
