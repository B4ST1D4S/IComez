<?php

namespace App\Filament\Resources\ShippingZones;

use App\Filament\Resources\ShippingZones\Pages\ManageShippingZones;
use App\Filament\Support\Fields;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Support\CurrentOrganization;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Zonas y tarifas de envío (D-17). Solo las activas se ofrecen en el checkout.
 */
class ShippingZoneResource extends Resource
{
    protected static ?string $model = ShippingZone::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?string $modelLabel = 'zona de envío';

    protected static ?string $pluralModelLabel = 'zonas de envío';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $slug = 'zonas-de-envio';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
            ->components([
                TextInput::make('name')->label('Municipio o zona')->required()->maxLength(255)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('organization_id', app(CurrentOrganization::class)->id())),
                TextInput::make('delivery_estimate')->label('Tiempo de entrega (texto para el cliente)')->placeholder('24 a 48 horas')->maxLength(255),
                Fields::money('fee', 'Costo de envío al cliente')->required()->default(0),
                Fields::money('free_shipping_from', 'Envío gratis desde (subtotal)')->helperText('Vacío = nunca es gratis.'),
                Toggle::make('allows_cash_on_delivery')->label('Permite pago contra entrega')->default(true)->inline(false),
                Toggle::make('is_active')->label('Activa en la tienda')->default(false)->inline(false)
                    ->helperText('Revisa la tarifa antes de activarla.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        $cannotEdit = fn (ShippingZone $record): bool => ! (auth()->user()?->can('update', $record) ?? false);

        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                // Edición directa en la tabla, como una hoja de cálculo (D-40): se guarda al salir de la casilla.
                TextColumn::make('name')->label('Zona')->weight('medium')->searchable(),
                TextInputColumn::make('fee')->label('Envío al cliente ($)')->type('number')->inputMode('numeric')->step(1000)
                    ->rules(['required', 'integer', 'min:0', 'max:10000000'])->disabled($cannotEdit)->width('10rem'),
                TextInputColumn::make('free_shipping_from')->label('Gratis desde ($)')->type('number')->inputMode('numeric')->step(1000)
                    ->placeholder('Nunca')->rules(['nullable', 'integer', 'min:0', 'max:1000000000'])->disabled($cannotEdit)->width('10rem')
                    ->updateStateUsing(function (ShippingZone $record, mixed $state): ?int {
                        $record->update(['free_shipping_from' => filled($state) ? (int) $state : null]);

                        return $record->free_shipping_from;
                    }),
                TextInputColumn::make('delivery_estimate')->label('Tiempo de entrega')->placeholder('24 a 48 horas')
                    ->rules(['nullable', 'string', 'max:255'])->disabled($cannotEdit),
                ToggleColumn::make('allows_cash_on_delivery')->label('Contra entrega')->disabled($cannotEdit),
                ToggleColumn::make('is_active')->label('Activa')->disabled($cannotEdit),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (ShippingZone $record) => ! Order::query()->where('shipping_zone_id', $record->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageShippingZones::route('/'),
        ];
    }
}
