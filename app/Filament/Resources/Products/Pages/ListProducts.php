<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Actions\PrioritizeProducts;
use App\Enums\ProductStatus;
use App\Filament\Resources\CatalogSourceItems\CatalogSourceItemResource;
use App\Filament\Resources\Products\ProductBulkActions;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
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
            $this->storeOrderAction(),
            ActionGroup::make([
                Action::make('exportAll')->label('Exportar pestaña a Excel')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn () => ProductBulkActions::export(($this->getFilteredTableQuery()?->with(['category', 'brand', 'organization', 'defaultVariant.offers.supplier'])->limit(10000)->get() ?? new Collection)->whereInstanceOf(Product::class))),
                ProductBulkActions::importFromSpreadsheet(),
            ])->label('Excel')->icon(Heroicon::OutlinedTableCells)->button()->color('gray'),
            CreateAction::make(),
        ];
    }

    /**
     * «Primero en la tienda» (D-53): palabras en el orden deseado; los productos que las
     * tienen en el nombre o la referencia salen primero en la tienda, en ese orden.
     */
    private function storeOrderAction(): Action
    {
        return Action::make('storeOrder')
            ->label('Primero en la tienda')
            ->icon(Heroicon::OutlinedTrophy)
            ->color('gray')
            ->visible(fn () => auth()->user()?->can('products.update') ?? false)
            ->modalHeading('Primero en la tienda')
            ->modalDescription('Escribe palabras en el orden en que quieres que salgan. Los productos publicados que las tengan en el nombre o la referencia pasan de primeros en «Destacados», en cada categoría y en la portada.')
            ->modalIcon(Heroicon::OutlinedTrophy)
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Ordenar la tienda')
            ->fillForm(fn (): array => [
                'keywords' => Organization::query()->findOrFail(app(CurrentOrganization::class)->id())->store_priority_keywords ?? [],
                'replace' => true,
            ])
            ->schema([
                TagsInput::make('keywords')->label('Palabras, en orden (la primera sale primero)')
                    ->placeholder('Escribe y presiona Enter: go kart, consola, airpods…')
                    ->splitKeys([',', 'Tab'])->reorderable()->required()
                    ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Arrastra las palabras para cambiar el orden. Basta con una parte del nombre: «patinet» encuentra patineta y patinetas. Sin importar mayúsculas.'),
                Select::make('category_id')->label('Solo en esta categoría (opcional)')
                    ->options(fn () => CatalogSourceItemResource::categoryOptions())
                    // Las categorías llegan con la ventana (sin una segunda consulta que se quede «Cargando…»).
                    ->dynamicOptions(false)
                    ->placeholder('Todas las categorías')->native(false)->searchable(),
                Toggle::make('replace')->label('Reemplazar el orden anterior')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Apagado: los productos nuevos se suman después de los que ya estaban de primeros.'),
            ])
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('clearOrder', arguments: ['clear' => true])
                    ->label('Quitar el orden')->color('gray')->icon(Heroicon::OutlinedXMark),
            ])
            ->action(function (array $data, array $arguments): void {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);
                $prioritize = app(PrioritizeProducts::class);

                if ($arguments['clear'] ?? false) {
                    $cleared = $prioritize->clear($user);
                    Notification::make()->success()->title('Orden quitado')->body("{$cleared} productos vuelven al orden de siempre.")->send();

                    return;
                }

                $category = filled($data['category_id'] ?? null) ? Category::query()->find((int) $data['category_id']) : null;
                $found = $prioritize->handle(array_values((array) ($data['keywords'] ?? [])), $user, $category, (bool) ($data['replace'] ?? true));
                $total = array_sum($found);
                $missing = array_keys(array_filter($found, fn (int $count) => $count === 0));
                $summary = collect($found)->filter()->map(fn (int $count, string $word) => "{$word} ({$count})")->join(', ');

                Notification::make()->{$total > 0 ? 'success' : 'warning'}()
                    ->title($total > 0 ? "{$total} productos de primeros en la tienda" : 'Ningún producto publicado tiene esas palabras')
                    ->body(trim(($summary !== '' ? 'Orden: '.$summary.'.' : '').($missing !== [] ? ' Sin resultados: '.implode(', ', $missing).' (revisa cómo está escrito en el nombre).' : '')))
                    ->persistent()->send();
            });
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
        $duplicates = fn (Builder $query) => $query->whereNull('merged_into_id')->whereNotIn('status', [ProductStatus::Archived->value, ProductStatus::Rejected->value])->whereRaw('lower(products.reference) in ('.Product::DUPLICATE_REFERENCES_SQL.')', [app(CurrentOrganization::class)->id()]);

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
