<?php

namespace App\Filament\Resources\Products\Tables;

use App\Domain\Catalog\Actions\ApplySuggestedPrice;
use App\Domain\Catalog\Actions\BulkUpdateProducts;
use App\Domain\Catalog\Actions\UpdateVariantPrice;
use App\Domain\Catalog\CatalogRuleException;
use App\Filament\Resources\CatalogSourceItems\CatalogSourceItemResource;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Support\Fields;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Illuminate\Database\Eloquent\Collection;

/**
 * Edición rápida de productos (ADR-016): con «Edición rápida» la tabla muestra campos
 * editables en cada fila (se guardan al salir del campo) y «Editar en lote» cambia
 * varios productos a la vez. Todo pasa por las reglas del dominio (permisos, mínimo de
 * precio e historial).
 */
final class ProductQuickEdit
{
    public static function isOn(mixed $livewire): bool
    {
        return $livewire instanceof ListProducts && $livewire->quickEdit;
    }

    /** @return list<Column> */
    public static function columns(): array
    {
        $off = fn ($livewire) => ! self::isOn($livewire);
        $canSeeCosts = fn (): bool => auth()->user()?->can('offers.view_costs') ?? false;

        return [
            TextInputColumn::make('quick_name')->label('Producto')->hidden($off)
                ->rules(['required', 'string', 'min:3', 'max:180'])
                ->state(fn (Product $record) => $record->name)
                ->updateStateUsing(fn (Product $record, $state) => $record->update(['name' => trim((string) $state)]))
                ->extraAttributes(['style' => 'min-width:15rem']),
            SelectColumn::make('quick_category')->label('Categoría')->hidden($off)
                ->state(fn (Product $record) => $record->category_id)
                ->updateStateUsing(fn (Product $record, $state) => $record->update(['category_id' => filled($state) ? (int) $state : null]))
                ->options(fn () => CatalogSourceItemResource::categoryOptions())
                ->placeholder('Sin categoría')->native(false)->searchableOptions()
                ->extraAttributes(['style' => 'min-width:11rem']),
            TextInputColumn::make('quick_cost')->label('Costo')->hidden($off)->visible($canSeeCosts)
                ->type('number')->rules(['nullable', 'integer', 'min:1'])
                ->state(fn (Product $record) => ($offer = $record->defaultVariant?->costOffer()) === null || $offer->cost_pending ? null : $offer->cost)
                ->placeholder('Pendiente')
                ->disabled(fn () => ! (auth()->user()?->can('offers.manage') ?? false))
                ->updateStateUsing(function (Product $record, $state): void {
                    $offer = $record->defaultVariant?->costOffer();

                    if ($offer === null || blank($state)) {
                        return;
                    }

                    abort_unless(self::user()->can('offers.manage'), 403);
                    $offer->costChangeSource = 'manual';
                    $offer->update(['cost' => (int) $state, 'cost_pending' => false]);
                })
                ->extraAttributes(['style' => 'width:7rem']),
            TextInputColumn::make('margin_percent')->label('Ganancia %')->hidden($off)->visible($canSeeCosts)
                ->type('number')->rules(['nullable', 'numeric', 'min:0', 'max:90'])
                ->state(fn (Product $record) => $record->margin_percent !== null ? rtrim(rtrim($record->margin_percent, '0'), '.') : null)
                ->updateStateUsing(function (Product $record, $state): void {
                    $record->update(['margin_percent' => filled($state) ? (string) $state : null, 'margin_amount' => filled($state) ? null : $record->margin_amount]);
                })
                ->extraAttributes(['style' => 'width:6rem']),
            TextColumn::make('suggested')->label('Sugerido')->hidden($off)->visible($canSeeCosts)->alignEnd()->color('gray')
                ->state(fn (Product $record) => ProductsTable::breakdown($record)?->minimumPrice)
                ->formatStateUsing(fn ($state) => Fields::cop((int) $state))->placeholder('—'),
            TextInputColumn::make('quick_price')->label('Precio')->hidden($off)
                ->type('number')->rules(['nullable', 'integer', 'min:1'])
                ->state(fn (Product $record) => $record->defaultVariant?->price)
                ->disabled(fn () => ! (auth()->user()?->can('prices.update') ?? false))
                ->updateStateUsing(function (Product $record, $state): void {
                    $variant = $record->defaultVariant;

                    if ($variant === null) {
                        return;
                    }

                    $variant->setRelation('product', $record);

                    try {
                        app(UpdateVariantPrice::class)->handle($variant, filled($state) ? (int) $state : null, self::user());
                    } catch (CatalogRuleException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();
                    }
                })
                ->extraAttributes(['style' => 'width:8rem']),
            ToggleColumn::make('quick_featured')->label('Destacado')->hidden($off)->alignCenter()
                ->state(fn (Product $record) => $record->is_featured)
                ->updateStateUsing(fn (Product $record, $state) => $record->update(['is_featured' => (bool) $state])),
        ];
    }

    public static function bulkEdit(): BulkAction
    {
        return BulkAction::make('bulkEdit')
            ->label('Editar en lote')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('primary')
            ->visible(fn () => auth()->user()?->can('products.update') ?? false)
            ->modalDescription('Solo cambia lo que llenes; lo que dejes vacío queda igual.')
            ->modalSubmitActionLabel('Aplicar a los seleccionados')
            ->schema([
                Select::make('category_id')->label('Categoría')->placeholder('Sin cambio')->searchable()
                    ->options(fn () => CatalogSourceItemResource::categoryOptions()),
                ToggleButtons::make('margin_mode')->label('Ganancia')->inline()->default('keep')
                    ->options(['keep' => 'Sin cambio', 'percent' => '% sobre la venta', 'amount' => 'Pesos fijos'])
                    ->live(),
                TextInput::make('margin_percent')->label('Ganancia %')->numeric()->minValue(0)->maxValue(90)->suffix('%')
                    ->visible(fn (Get $get) => $get('margin_mode') === 'percent')->required(fn (Get $get) => $get('margin_mode') === 'percent'),
                Fields::money('margin_amount', 'Ganancia en pesos por unidad')
                    ->visible(fn (Get $get) => $get('margin_mode') === 'amount')->required(fn (Get $get) => $get('margin_mode') === 'amount'),
                ToggleButtons::make('is_featured')->label('Destacado')->inline()->default('keep')
                    ->options(['keep' => 'Sin cambio', 'yes' => 'Sí', 'no' => 'No']),
                Toggle::make('apply_price')->label('Después, poner el precio sugerido')
                    ->helperText('Recalcula con la nueva ganancia (costo + gastos + ganancia + IVA).')
                    ->visible(fn () => auth()->user()?->can('prices.update') ?? false),
            ])
            ->action(function (Collection $records, array $data): void {
                $products = $records->whereInstanceOf(Product::class);
                $amount = $data['margin_amount'] ?? null;

                try {
                    $changed = app(BulkUpdateProducts::class)->applyToMany($products, [
                        'category_id' => filled($data['category_id'] ?? null) ? (int) $data['category_id'] : null,
                        'margin_percent' => ($data['margin_mode'] ?? 'keep') === 'percent' ? (string) $data['margin_percent'] : null,
                        'margin_amount' => ($data['margin_mode'] ?? 'keep') === 'amount' && $amount !== null ? (int) str_replace('.', '', (string) $amount) : null,
                        'is_featured' => match ($data['is_featured'] ?? 'keep') {
                            'yes' => true, 'no' => false, default => null
                        },
                    ], self::user());
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                $priced = 0;
                $failed = [];

                if ($data['apply_price'] ?? false) {
                    foreach ($products as $product) {
                        try {
                            $priced += app(ApplySuggestedPrice::class)->handle($product->fresh() ?? $product, self::user());
                        } catch (CatalogRuleException $exception) {
                            $failed[] = "{$product->code}: {$exception->getMessage()}";
                        }
                    }
                }

                Notification::make()
                    ->status($failed === [] ? 'success' : 'warning')
                    ->title("{$changed} productos actualizados".(($data['apply_price'] ?? false) ? " · {$priced} precios nuevos" : ''))
                    ->body($failed === [] ? null : 'Sin precio sugerido: '.implode(' · ', array_slice($failed, 0, 4)))
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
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
