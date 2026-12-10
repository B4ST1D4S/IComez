<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Enums\AvailabilityStatus;
use App\Enums\CostBasis;
use App\Enums\SupplierStatus;
use App\Filament\Support\Fields;
use App\Models\Supplier;
use App\Support\MediaStorage;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Carga manual rápida (ADR-006): foto, nombre, proveedor y costo en una sola pantalla,
 * pensada también para el celular. Crea producto + variante + oferta.
 */
class QuickProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Producto')
                    ->columns(2)
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('name')->label('Nombre del producto')->required()->maxLength(255)
                            ->placeholder('Ej. Audífonos Bluetooth X15 negros')->columnSpanFull()->autofocus(),
                        Select::make('category_id')->label('Categoría')
                            ->relationship('category', 'name', fn ($query) => $query->where('is_active', true)->orderBy('sort_order'))
                            ->searchable()->preload()->required(),
                        ProductForm::brandSelect(),
                        TextInput::make('short_description')->label('Descripción corta')->maxLength(500)->columnSpanFull(),
                    ]),

                Section::make('Fotos')
                    ->columnSpan(1)
                    ->schema([
                        FileUpload::make('images')->hiddenLabel()->multiple()->reorderable()->image()->imageEditor()
                            ->disk(MediaStorage::DISK)->visibility(MediaStorage::uploadVisibility())->directory('products')->maxFiles(10)->maxSize(4096)
                            ->panelLayout('grid')
                            ->helperText('La primera foto es la principal. Máx. 4 MB por foto.'),
                    ]),

                Section::make('Proveedor y costo')
                    ->description('Lo que te cobra el proveedor. Es confidencial: nunca se muestra en la tienda.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('supplier_id')->label('Proveedor')
                            ->options(fn () => Supplier::query()->where('status', SupplierStatus::Active)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()->required()
                            ->createOptionForm([
                                TextInput::make('name')->label('Nombre comercial')->required(),
                                TextInput::make('city')->label('Ciudad')->default('Cali'),
                            ])
                            ->createOptionUsing(fn (array $data): int => Supplier::query()->create($data)->id),
                        TextInput::make('supplier_reference')->label('Referencia del proveedor')->maxLength(255),
                        TextInput::make('barcode')->label('Código de barras (EAN)')->maxLength(40),
                        Fields::money('cost', 'Costo sin IVA')->required()->minValue(1),
                        Fields::taxRate('cost_tax_rate', 'IVA que cobra el proveedor')->required()->default('19.00')
                            ->helperText('Si el proveedor no cobra IVA, elige 0 %.'),
                        ToggleButtons::make('cost_basis')->label('El costo es')->options(CostBasis::class)
                            ->default(CostBasis::Unit->value)->inline()->live()->required(),
                        TextInput::make('units_per_basis')->label('Unidades por paquete/caja')->numeric()->minValue(2)->required()
                            ->visible(fn (Get $get) => ! in_array($get('cost_basis'), [CostBasis::Unit, CostBasis::Unit->value], true)),
                        Fields::money('inbound_cost', 'Transporte/recogida por unidad')->default(0),
                        Select::make('availability_status')->label('Disponibilidad')->options(AvailabilityStatus::class)
                            ->default(AvailabilityStatus::ReportedAvailable->value)->native(false)->required(),
                        TextInput::make('reported_quantity')->label('Cantidad que reporta')->numeric()->minValue(0),
                    ]),

                Section::make('Margen e IVA de venta')
                    ->description('Déjalos vacíos para usar los de la categoría.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        Fields::percent('margin_percent', 'Margen propio'),
                        Fields::taxRate('tax_rate', 'IVA de venta propio'),
                    ]),
            ]);
    }
}
