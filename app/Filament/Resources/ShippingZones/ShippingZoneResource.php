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
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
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
            ->columns(2)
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
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Zona')->weight('medium')->searchable()
                    ->description(fn (ShippingZone $record) => $record->delivery_estimate),
                TextColumn::make('fee')->label('Envío')->alignEnd()->formatStateUsing(fn ($state) => Fields::cop($state)),
                TextColumn::make('free_shipping_from')->label('Gratis desde')->alignEnd()->formatStateUsing(fn ($state) => Fields::cop($state))->placeholder('—'),
                IconColumn::make('allows_cash_on_delivery')->label('Contra entrega')->boolean(),
                ToggleColumn::make('is_active')->label('Activa'),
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
