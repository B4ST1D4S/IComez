<?php

namespace App\Filament\Resources\Orders;

use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Orders\RelationManagers\StatusChangesRelationManager;
use App\Filament\Support\Fields;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use App\Models\SupplierConfirmation;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

/**
 * Pedidos (sección 15). Se ven con orders.view; los cambios de estado y pagos pasan
 * por las acciones de App\Domain\Orders desde la página del pedido.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'pedido';

    protected static ?string $pluralModelLabel = 'pedidos';

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?string $slug = 'pedidos';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $pending = Order::query()->where('status', OrderStatus::Pending->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Pedidos pendientes de confirmar';
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'customer_name', 'customer_phone'];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('placed_at', 'desc')
            // Se actualiza sola: pedidos nuevos y cambios del mensajero o del cliente sin recargar.
            ->poll('15s')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplierConfirmations.supplier', 'shipments', 'delivery.courier', 'payments']))
            ->columns([
                TextColumn::make('code')->label('Pedido')->fontFamily('mono')->size('sm')->searchable()->weight('medium')
                    ->description(fn (Order $record) => $record->channel->getLabel()),
                TextColumn::make('customer_name')->label('Cliente')->searchable()
                    ->description(fn (Order $record) => $record->customer_phone),
                ViewColumn::make('progress')->label('Progreso')->view('filament.orders.progress-compact'),
                TextColumn::make('shipping_zone_name')->label('Zona')->toggleable(),
                TextColumn::make('total')->label('Total')->alignEnd()->weight('semibold')->formatStateUsing(fn ($state) => Fields::cop($state))->sortable(),
                TextColumn::make('status')->label('Comercial')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_status')->label('Pago')->badge()
                    ->description(fn (Order $record) => $record->payment_method->getLabel()),
                TextColumn::make('logistics_status')->label('Logística')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('placed_at')->label('Fecha')->dateTime('d/m/Y g:i a', 'America/Bogota')->sortable()
                    ->description(fn (Order $record) => $record->placed_at->diffForHumans()),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado comercial')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('payment_status')->label('Estado de pago')->options(PaymentStatus::class)->multiple(),
                SelectFilter::make('logistics_status')->label('Estado logístico')->options(LogisticsStatus::class)->multiple(),
                SelectFilter::make('payment_method')->label('Método de pago')->options(PaymentMethod::class),
                SelectFilter::make('channel')->label('Canal')->options(SalesChannel::class),
                Filter::make('open')->label('Solo abiertos')->default()
                    ->query(fn (Builder $query) => $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value])),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
            ])
            ->recordUrl(fn (Order $record) => ViewOrder::getUrl(['record' => $record]));
    }

    /**
     * Ficha del pedido pensada para leerse sin bajar mucho: arriba el progreso con los datos
     * clave (cliente, total, saldo, pago) y debajo tarjetas compactas lado a lado. Pagos e
     * historial van en pestañas aparte (ViewOrder). Los estados no se repiten: los dice el
     * progreso.
     */
    public static function infolist(Schema $schema): Schema
    {
        $canSeeCosts = auth()->user()?->can('offers.view_costs') ?? false;
        $bogota = 'America/Bogota';

        return $schema->columns(3)->components([
            Section::make()
                ->columnSpanFull()
                ->schema([
                    ViewEntry::make('progress')->hiddenLabel()->view('filament.orders.progress'),
                ]),

            Section::make('Productos')
                ->icon(Heroicon::OutlinedShoppingBag)
                ->compact()
                ->columnSpan(['default' => 3, 'lg' => 2])
                ->schema([
                    // Filas compactas (se leen igual en el celular): producto a la izquierda,
                    // «cantidad × precio» y total a la derecha.
                    RepeatableEntry::make('items')->hiddenLabel()->columns(['default' => 3])
                        ->schema([
                            TextEntry::make('product_name')->hiddenLabel()->columnSpan(2)->weight('medium')
                                ->formatStateUsing(fn ($state, OrderItem $record) => $record->displayName())
                                ->helperText(fn (OrderItem $record) => collect([$record->supplierShortCode(), $record->sku, $record->fulfillment_source->getLabel()])->filter()->implode(' · ')),
                            TextEntry::make('line_total')->hiddenLabel()->alignEnd()->weight('semibold')
                                ->formatStateUsing(fn ($state) => Fields::cop($state))
                                ->helperText(fn (OrderItem $record) => $record->quantity.' × '.Fields::cop($record->unit_price)
                                    .($canSeeCosts && $record->unit_cost !== null ? ' · costo '.Fields::cop($record->unit_cost) : '')),
                        ]),
                    TextEntry::make('totals')->hiddenLabel()->alignEnd()
                        ->state(fn (Order $record) => collect([
                            'Subtotal '.Fields::cop($record->subtotal),
                            'Envío '.($record->shipping_fee === 0 ? 'gratis' : Fields::cop($record->shipping_fee)),
                            $record->tax_total > 0 ? 'IVA incluido '.Fields::cop($record->tax_total) : null,
                        ])->filter()->implode('  ·  '))
                        ->color('gray')->size('sm'),
                ]),

            Section::make('Cliente')
                ->icon(Heroicon::OutlinedUser)
                ->compact()
                ->columnSpan(['default' => 3, 'lg' => 1])
                ->schema([
                    TextEntry::make('customer_name')->hiddenLabel()->weight('semibold')
                        ->helperText(fn (Order $record) => $record->customer->code.($record->customer_email ? ' · '.$record->customer_email : '')),
                    TextEntry::make('customer_phone')->hiddenLabel()->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('primary')
                        ->url(fn (Order $record) => 'https://wa.me/'.$record->customer_phone, shouldOpenInNewTab: true),
                    TextEntry::make('address')->hiddenLabel()->icon(Heroicon::OutlinedMapPin)
                        ->formatStateUsing(fn (Order $record) => collect([$record->address, $record->address_details])->filter()->implode(', '))
                        ->helperText(fn (Order $record) => collect([$record->neighborhood, $record->shipping_zone_name])->filter()->implode(' · ')),
                    TextEntry::make('delivery_location')->hiddenLabel()->size('sm')->color('primary')->icon(Heroicon::OutlinedMapPin)
                        ->visible(fn (Order $record) => $record->hasDeliveryLocation())
                        ->state(fn (Order $record) => 'Ubicación del cliente'.($record->delivery_location_accuracy ? " (±{$record->delivery_location_accuracy} m)" : ''))
                        ->url(fn (Order $record) => $record->deliveryMapUrl(), shouldOpenInNewTab: true),
                    TextEntry::make('customer_notes')->hiddenLabel()->icon(Heroicon::OutlinedChatBubbleBottomCenterText)->color('gray')
                        ->formatStateUsing(fn (string $state) => '«'.$state.'»')
                        ->visible(fn (Order $record) => filled($record->customer_notes)),
                ]),

            Section::make('Proveedor')
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->description('Cada pedido se le consulta: si confirma todo, se confirma solo.')
                ->compact()
                ->columnSpan(['default' => 3, 'md' => 1])
                ->visible(fn (Order $record) => $record->supplierConfirmations()->exists())
                ->schema([
                    RepeatableEntry::make('supplierConfirmations')->hiddenLabel()->contained(false)->schema([
                        TextEntry::make('supplier.name')->hiddenLabel()->weight('semibold')
                            ->helperText(fn (SupplierConfirmation $record) => match ($record->responded_via) {
                                'link' => 'Respondió por su enlace · '.$record->responded_at?->timezone('America/Bogota')->format('d/m g:i a'),
                                'catalog' => 'Confirmado por su catálogo · '.$record->responded_at?->timezone('America/Bogota')->format('d/m g:i a'),
                                'api' => 'Confirmado por su API · '.$record->responded_at?->timezone('America/Bogota')->format('d/m g:i a'),
                                'panel' => 'Registrado en el panel · '.$record->responded_at?->timezone('America/Bogota')->format('d/m g:i a'),
                                default => $record->isExpired() ? 'El enlace venció' : 'Esperando respuesta',
                            }),
                        TextEntry::make('status')->hiddenLabel()->badge(),
                        TextEntry::make('items')->hiddenLabel()->size('sm')
                            ->state(fn (SupplierConfirmation $record) => collect($record->items)->map(fn (array $item) => match ($item['available']) {
                                true => '✅ ', false => '❌ ', default => '⏳ ',
                            }.$item['quantity'].' × '.$item['name'])->implode("\n"))
                            ->extraAttributes(['style' => 'white-space:pre-line']),
                        TextEntry::make('response_note')->hiddenLabel()->color('gray')->size('sm')
                            ->visible(fn (SupplierConfirmation $record) => filled($record->response_note)),
                    ]),
                ]),

            Section::make('Envío y entrega')
                ->icon(Heroicon::OutlinedTruck)
                ->compact()
                ->columnSpan(['default' => 3, 'md' => 1])
                ->visible(fn (Order $record) => $record->delivery !== null || $record->shipments()->exists())
                ->schema([
                    RepeatableEntry::make('shipments')->hiddenLabel()->contained(false)
                        ->visible(fn (Order $record) => $record->shipments()->exists())
                        ->schema([
                            TextEntry::make('tracking_number')->hiddenLabel()->weight('semibold')->copyable()
                                ->icon(Heroicon::OutlinedDocumentText)
                                ->prefix(fn (Shipment $record) => ($record->kind === 'return' ? 'Devolución · ' : '').$record->carrier.' · ')
                                ->url(fn (Shipment $record) => $record->trackingUrl(), shouldOpenInNewTab: true)
                                ->helperText(fn (Shipment $record) => $record->shipped_at->timezone('America/Bogota')->format('d/m g:i a').($record->registrar ? ' · '.$record->registrar->name : '')),
                            TextEntry::make('guide')->hiddenLabel()->state('Ver guía')->color('primary')->size('sm')
                                ->url(fn (Shipment $record) => Storage::disk(Shipment::GUIDE_DISK)->temporaryUrl($record->guide_path, now()->addMinutes(10)), shouldOpenInNewTab: true),
                        ]),
                    TextEntry::make('delivery.courier.name')->label('Mensajero')->icon(Heroicon::OutlinedUser)
                        ->visible(fn (Order $record) => $record->delivery !== null)
                        ->helperText(fn (Order $record) => $record->delivery === null ? null : collect([
                            $record->delivery->status->getLabel(),
                            $record->delivery->started_at ? 'salió '.$record->delivery->started_at->timezone('America/Bogota')->format('g:i a') : null,
                            $record->delivery->delivered_at === null && $record->delivery->started_at ? $record->delivery->currentProgress().' % del recorrido' : null,
                            $record->delivery->delivered_at ? 'entregó '.$record->delivery->delivered_at->timezone('America/Bogota')->format('d/m g:i a').' a '.$record->delivery->recipient_name : null,
                        ])->filter()->implode(' · ')),
                    TextEntry::make('delivery.issue_note')->label('Novedad')->color('danger')
                        ->visible(fn (Order $record) => filled($record->delivery?->issue_note)),
                    TextEntry::make('delivery_maps')->hiddenLabel()->size('sm')->color('primary')
                        ->visible(fn (Order $record) => $record->delivery?->hasDestination() || $record->delivery?->last_lat !== null)
                        ->state(fn (Order $record) => $record->delivery?->last_lat !== null ? 'Última posición del mensajero' : 'Ubicación compartida por el cliente')
                        ->url(fn (Order $record) => $record->delivery?->last_lat !== null
                            ? 'https://www.google.com/maps?q='.$record->delivery->last_lat.','.$record->delivery->last_lng
                            : ($record->delivery?->hasDestination() ? 'https://www.google.com/maps?q='.$record->delivery->destination_lat.','.$record->delivery->destination_lng : null), shouldOpenInNewTab: true),
                    Grid::make(2)
                        ->visible(fn (Order $record) => $record->delivery?->photo_path !== null)
                        ->schema([
                            ImageEntry::make('delivery.photo_path')->label('Foto')->disk(Delivery::PROOF_DISK)->visibility('private')->imageHeight(90),
                            ImageEntry::make('delivery.signature_path')->label('Firma')->disk(Delivery::PROOF_DISK)->visibility('private')->imageHeight(90)
                                ->extraImgAttributes(['class' => 'bg-white rounded-lg']),
                        ]),
                ]),

            Section::make('Registro')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->compact()
                ->columnSpan(['default' => 3, 'md' => 1])
                ->columns(2)
                ->schema([
                    TextEntry::make('channel')->label('Canal'),
                    TextEntry::make('seller.name')->label('Vendedor')->placeholder('Sin vendedor')
                        ->helperText(fn (Order $record) => $record->commission !== null
                            ? 'Comisión: '.$record->commission->status->getLabel().($record->commission->amount > 0 ? ' · '.Fields::cop($record->commission->amount) : '')
                            : null),
                    TextEntry::make('confirmed_at')->label('Confirmado')->dateTime('d/m/Y g:i a', $bogota)->placeholder('—'),
                    TextEntry::make('data_consent_at')->label('Datos autorizados')->dateTime('d/m/Y', $bogota)->placeholder('—')
                        ->helperText(fn (Order $record) => $record->data_consent_version ? 'Política '.$record->data_consent_version : null),
                    TextEntry::make('cancellation_reason')->label('Motivo de cancelación')->color('danger')->columnSpanFull()
                        ->visible(fn (Order $record) => $record->cancellation_reason !== null),
                    TextEntry::make('internal_notes')->label('Notas internas')->placeholder('—')->columnSpanFull(),
                ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [
            PaymentsRelationManager::class,
            StatusChangesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'create' => CreateOrder::route('/registrar'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
