<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Domain\Catalog\Actions\UpdateVariantPrice;
use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Inventory\RecordInventoryMovement;
use App\Domain\Pricing\InvalidPricingException;
use App\Domain\Pricing\PriceBreakdown;
use App\Domain\Pricing\VariantPricing;
use App\Enums\InventoryMovementType;
use App\Filament\Support\Fields;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Variantes (SKU) del producto: precio publicado, cálculo de precio mínimo y stock propio.
 */
class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'Variantes y precios';

    protected static ?string $modelLabel = 'variante';

    protected static ?string $pluralModelLabel = 'variantes';

    public function form(Schema $schema): Schema
    {
        // Campos cortos en una cuadrícula pareja y las opciones a lo ancho al final (D-50).
        return $schema->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->components([
            TextInput::make('name')->label('Nombre de la variante')->placeholder('Negro / Talla M')->maxLength(255),
            TextInput::make('sku')->label('SKU')->required()->maxLength(40)
                ->default(fn () => $this->product()->code.'-'.($this->product()->variants()->count() + 1)),
            TextInput::make('barcode')->label('Código de barras (EAN)')->maxLength(40),
            Fields::money('compare_at_price', 'Precio «antes» (promoción)'),
            TextInput::make('weight_grams')->label('Peso (gramos)')->numeric()->minValue(0),
            Toggle::make('is_active')->label('Activa')->default(true)->inline(false),
            KeyValue::make('options')->label('Opciones')->keyLabel('Atributo')->valueLabel('Valor')
                ->default(['color' => ''])->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $canSeeCosts = auth()->user()?->can('offers.view_costs') ?? false;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['offers', 'product.organization', 'product.category.parent']))
            ->columns([
                TextColumn::make('sku')->label('SKU')->fontFamily('mono')->size('sm'),
                TextColumn::make('name')->label('Variante')->placeholder('Predeterminada'),
                TextColumn::make('cost')->label('Costo unidad')->alignEnd()->visible($canSeeCosts)
                    ->state(fn (ProductVariant $record) => $this->breakdown($record)?->unitCost)
                    ->formatStateUsing(fn ($state) => Fields::cop($state))->placeholder('—'),
                TextColumn::make('minimum')->label('Precio sugerido')->alignEnd()->visible($canSeeCosts)
                    ->state(fn (ProductVariant $record) => $this->breakdown($record)?->minimumPrice)
                    ->formatStateUsing(fn ($state) => Fields::cop($state))
                    ->placeholder('Falta configurar')->color('gray'),
                TextColumn::make('price')->label('Precio publicado')->alignEnd()->weight('semibold')
                    ->formatStateUsing(fn ($state) => Fields::cop($state))->placeholder('Sin precio')
                    ->color(fn (ProductVariant $record) => $record->price !== null && ($b = $this->breakdown($record)) && $b->isBelowMinimum($record->price) ? 'danger' : null),
                TextColumn::make('margin')->label('Margen real')->alignEnd()->visible($canSeeCosts)
                    ->state(function (ProductVariant $record): ?string {
                        $breakdown = $this->breakdown($record);

                        return $breakdown && $record->price ? $breakdown->analyze($record->price)['margin_percent'].' %' : null;
                    })->placeholder('—'),
                TextColumn::make('own_stock')->label('Stock propio')->numeric()->alignEnd(),
                IconColumn::make('is_active')->label('Activa')->boolean(),
            ])
            ->headerActions([
                CreateAction::make()->label('Agregar variante')->modalWidth('4xl'),
            ])
            ->recordActions([
                $this->setPriceAction(),
                $this->inventoryAction(),
                EditAction::make()->iconButton()->modalWidth('4xl'),
                DeleteAction::make()->iconButton(),
            ]);
    }

    private function setPriceAction(): Action
    {
        return Action::make('setPrice')
            ->label('Precio')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('success')
            ->visible(fn () => auth()->user()?->can('prices.update'))
            ->modalHeading(fn (ProductVariant $record) => 'Precio de venta — '.($record->name ?? 'predeterminada'))
            ->modalWidth('lg')
            ->fillForm(fn (ProductVariant $record) => [
                'price' => $record->price ?? $this->breakdown($record)?->minimumPrice,
            ])
            ->schema(fn (ProductVariant $record) => [
                Text::make($this->priceSummary($record))->columnSpanFull(),
                Fields::money('price', 'Precio al público (IVA incluido)')->required()->minValue(1),
                Textarea::make('reason')->label('Motivo del cambio')->rows(2)
                    ->helperText('Obligatorio si vendes por debajo del mínimo.'),
            ])
            ->action(function (ProductVariant $record, array $data, Action $action): void {
                try {
                    app(UpdateVariantPrice::class)->handle($record, (int) $data['price'], auth()->user(), $data['reason'] ?? null);
                    Notification::make()->success()->title('Precio actualizado')->send();
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }
            });
    }

    private function inventoryAction(): Action
    {
        return Action::make('inventory')
            ->label('Stock')
            ->icon(Heroicon::OutlinedCube)
            ->color('gray')
            ->visible(fn () => auth()->user()?->can('inventory.adjust'))
            ->modalHeading('Movimiento de stock propio')
            ->modalDescription('Solo para unidades que IComez tiene físicamente. Lo del proveedor se maneja en Ofertas.')
            ->modalWidth('md')
            ->schema([
                Select::make('type')->label('Tipo')->options(InventoryMovementType::class)->required()->native(false),
                TextInput::make('quantity')->label('Cantidad')->numeric()->required()->integer()
                    ->helperText('En ajustes usa negativo para restar.'),
                TextInput::make('reason')->label('Motivo')->maxLength(255),
            ])
            ->action(function (ProductVariant $record, array $data, Action $action): void {
                try {
                    app(RecordInventoryMovement::class)->handle(
                        $record,
                        InventoryMovementType::from($data['type'] instanceof InventoryMovementType ? $data['type']->value : $data['type']),
                        (int) $data['quantity'],
                        auth()->user(),
                        $data['reason'] ?? null,
                    );
                    Notification::make()->success()->title('Stock actualizado: '.$record->own_stock.' unidades')->send();
                } catch (CatalogRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }
            });
    }

    private function priceSummary(ProductVariant $record): string
    {
        $pricing = app(VariantPricing::class);
        $missing = $pricing->missingRequirements($record);

        if ($missing !== []) {
            return 'No se puede calcular el precio mínimo: '.implode(' ', $missing);
        }

        $breakdown = $pricing->breakdown($record);

        return sprintf(
            'Costo por unidad: %s · Costo total con gastos: %s · Precio sugerido: %s',
            Fields::cop($breakdown->unitCost),
            Fields::cop($breakdown->fixedCosts),
            Fields::cop($breakdown->minimumPrice),
        );
    }

    /** @var array<int, ?PriceBreakdown> */
    private array $breakdowns = [];

    private function breakdown(ProductVariant $record): ?PriceBreakdown
    {
        if (! array_key_exists($record->id, $this->breakdowns)) {
            if (! $record->relationLoaded('product')) {
                $record->setRelation('product', $this->product());
            }

            try {
                $this->breakdowns[$record->id] = app(VariantPricing::class)->breakdown($record);
            } catch (InvalidPricingException) {
                $this->breakdowns[$record->id] = null;
            }
        }

        return $this->breakdowns[$record->id];
    }

    /** Producto dueño de la relación, con su tipo concreto. */
    private function product(): Product
    {
        $owner = $this->getOwnerRecord();

        if (! $owner instanceof Product) {
            throw new \LogicException('Este gestor solo se usa en productos.');
        }

        return $owner;
    }
}
