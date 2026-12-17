<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Enums\AvailabilityStatus;
use App\Enums\CostBasis;
use App\Filament\Support\Fields;
use App\Models\OfferCostChange;
use App\Models\Product;
use App\Models\SupplierOffer;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Ofertas de proveedores de todas las variantes del producto (costos confidenciales).
 * Solo visible con el permiso offers.view_costs (SupplierOfferPolicy).
 */
class OffersRelationManager extends RelationManager
{
    protected static string $relationship = 'offers';

    protected static ?string $title = 'Ofertas de proveedores';

    protected static ?string $modelLabel = 'oferta';

    protected static ?string $pluralModelLabel = 'ofertas';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('offers.view_costs') ?? false;
    }

    public function form(Schema $schema): Schema
    {
        // Tres columnas parejas en computador, dos en tableta y una en celular (D-50).
        return $schema->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->components([
            Select::make('product_variant_id')->label('Variante')
                ->options(fn () => $this->product()->variants()->get()->mapWithKeys(fn ($v) => [$v->id => $v->name ?? 'Predeterminada ('.$v->sku.')']))
                ->default(fn () => $this->product()->variants()->where('is_default', true)->value('id'))
                ->required()->native(false),
            Select::make('supplier_id')->label('Proveedor')->relationship('supplier', 'name')->searchable()->preload()->required(),
            TextInput::make('supplier_reference')->label('Referencia del proveedor')->maxLength(255),
            Fields::money('cost', 'Costo sin IVA')->required()->minValue(1),
            Fields::taxRate('cost_tax_rate', 'IVA que cobra el proveedor')->required(),
            Fields::money('inbound_cost', 'Transporte/recogida por unidad')->default(0)->required(),
            ToggleButtons::make('cost_basis')->label('El costo es')->options(CostBasis::class)->default(CostBasis::Unit->value)->inline()->live()->required(),
            TextInput::make('units_per_basis')->label('Unidades por paquete/caja')->numeric()->minValue(1)->default(1)->required()
                ->visible(fn (Get $get) => ! in_array($get('cost_basis'), [CostBasis::Unit, CostBasis::Unit->value], true)),
            TextInput::make('lead_time_days')->label('Días de entrega')->numeric()->minValue(0),
            Select::make('availability_status')->label('Disponibilidad')->options(AvailabilityStatus::class)->required()->native(false)
                ->default(AvailabilityStatus::ReportedAvailable->value),
            TextInput::make('reported_quantity')->label('Cantidad reportada')->numeric()->minValue(0),
            Toggle::make('is_active')->label('Activa')->default(true)->inline(false),
            Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                Textarea::make('warranty')->label('Garantía')->rows(2),
                Textarea::make('notes')->label('Notas')->rows(2),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'variant']))
            ->defaultSort('cost')
            ->columns([
                TextColumn::make('code')->label('Oferta')->fontFamily('mono')->size('sm'),
                TextColumn::make('supplier.name')->label('Proveedor')->weight('medium')
                    ->description(fn (SupplierOffer $record) => $record->supplier_reference),
                TextColumn::make('variant.name')->label('Variante')->placeholder('Predeterminada'),
                TextColumn::make('cost')->label('Costo sin IVA')->alignEnd()
                    ->formatStateUsing(fn ($state, SupplierOffer $record) => Fields::cop($state).($record->cost_basis !== CostBasis::Unit ? " / {$record->units_per_basis} u." : '')),
                TextColumn::make('availability_status')->label('Disponibilidad')->badge()
                    ->description(fn (SupplierOffer $record) => $record->availability_updated_at?->diffForHumans()),
                TextColumn::make('reported_quantity')->label('Cant.')->numeric()->alignEnd()->placeholder('—'),
                TextColumn::make('supplier.priority')->label('Prioridad')->alignCenter()->placeholder('—')
                    ->tooltip('Se define en el proveedor. Desempata a igual costo: 1 primero.'),
                // A quién se le compra hoy: el más barato con existencias; a igual costo, la prioridad (D-35).
                IconColumn::make('in_use')->label('Se compra aquí')->boolean()->trueIcon(Heroicon::CheckBadge)->trueColor('success')->falseIcon(Heroicon::OutlinedMinus)->falseColor('gray')
                    ->state(fn (SupplierOffer $record) => $record->variant->costOffer()?->id === $record->id),
                IconColumn::make('preferred')->label('Preferida')->boolean()
                    ->tooltip('Desempata cuando el costo y la prioridad son iguales.')
                    ->state(fn (SupplierOffer $record) => $record->variant->preferred_offer_id === $record->id),
                IconColumn::make('is_active')->label('Activa')->boolean(),
            ])
            ->headerActions([
                CreateAction::make()->label('Agregar oferta')->modalWidth('4xl')
                    ->using(fn (array $data) => SupplierOffer::query()->create($data + ['availability_updated_at' => now()])),
            ])
            ->recordActions([
                Action::make('markPreferred')->label('Preferida')->icon(Heroicon::OutlinedStar)->color('warning')
                    ->visible(fn (SupplierOffer $record) => $record->variant->preferred_offer_id !== $record->id && auth()->user()?->can('offers.manage'))
                    ->action(function (SupplierOffer $record): void {
                        $record->variant->forceFill(['preferred_offer_id' => $record->id])->save();
                        Notification::make()->success()->title('Oferta preferida actualizada')->send();
                    }),
                Action::make('costHistory')->label('Historial')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->modalHeading('Historial del precio de compra')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Cerrar')
                    ->schema(fn (SupplierOffer $record) => [
                        Html::make(new HtmlString(
                            '<table style="width:100%;font-size:14px"><tr style="opacity:.6;text-align:left"><th>Fecha</th><th>Antes</th><th>Ahora</th><th>Origen</th><th>Usuario</th></tr>'
                            .$record->costChanges()->with('user')->limit(100)->get()->map(fn (OfferCostChange $change) => '<tr><td>'
                                .e($change->created_at?->timezone('America/Bogota')->format('d/m/Y g:i a')).'</td><td>'.Fields::cop($change->old_cost).'</td><td><strong>'
                                .Fields::cop($change->new_cost).'</strong></td><td>'.e(['manual' => 'Manual', 'import' => 'Importación', 'sync' => 'Sincronización', 'supplier' => 'Registrado por el proveedor'][$change->source] ?? $change->source)
                                .'</td><td>'.e($change->user_id === null ? 'Sistema' : $change->user->name).'</td></tr>')->implode('')
                            .'</table>'
                        )),
                    ]),
                EditAction::make()->iconButton()->modalWidth('4xl')
                    ->mutateDataUsing(function (array $data, SupplierOffer $record): array {
                        if (($data['availability_status'] ?? null) !== $record->availability_status->value || ($data['reported_quantity'] ?? null) !== $record->reported_quantity) {
                            $data['availability_updated_at'] = now();
                        }

                        return $data;
                    }),
            ]);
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
