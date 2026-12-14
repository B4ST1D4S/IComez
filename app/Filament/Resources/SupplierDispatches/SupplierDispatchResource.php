<?php

namespace App\Filament\Resources\SupplierDispatches;

use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierDispatches;
use App\Enums\SupplierDispatchStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\SupplierDispatches\Pages\ListSupplierDispatches;
use App\Filament\Support\Fields;
use App\Models\Supplier;
use App\Models\SupplierDispatch;
use App\Models\User;
use App\Support\Spreadsheet;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Mini módulo de guías de los proveedores que despachan ellos mismos (D-36): cada guía con
 * lo que se cobra, el costo, el domicilio del proveedor, la ganancia y si ya pagó lo recaudado.
 * Costo y ganancia solo con offers.view_costs.
 */
class SupplierDispatchResource extends Resource
{
    protected static ?string $model = SupplierDispatch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'guía';

    protected static ?string $pluralModelLabel = 'guías de proveedores';

    protected static ?string $navigationLabel = 'Guías de proveedores';

    protected static ?string $slug = 'guias-proveedores';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('orders.view') ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = SupplierDispatch::query()->whereIn('status', ['pending', 'incident'])->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Guías pendientes o con novedad';
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        $costs = fn (): bool => auth()->user()?->can('offers.view_costs') ?? false;
        $sum = fn (string $label, \Closure $value) => Summarizer::make()->label($label)
            ->using(fn (QueryBuilder $query) => $value(SupplierDispatch::query()->whereIn('id', $query->pluck('id'))->get()))
            ->formatStateUsing(fn ($state) => Fields::cop((int) $state));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'supplier', 'courier']))
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('code')->label('Guía')->fontFamily('mono')->size('sm')->searchable()
                    ->description(fn (SupplierDispatch $record) => $record->created_at->timezone('America/Bogota')->format('d/m/Y g:i a')),
                TextColumn::make('order.code')->label('Pedido')->searchable()
                    ->url(fn (SupplierDispatch $record) => OrderResource::getUrl('view', ['record' => $record->order]))
                    ->description(fn (SupplierDispatch $record) => $record->payment_method->getLabel()),
                TextColumn::make('supplier.name')->label('Proveedor')->weight(FontWeight::Medium)->searchable(),
                TextColumn::make('customer_name')->label('Cliente')->searchable()
                    ->description(fn (SupplierDispatch $record) => $record->city.' · '.$record->address),
                TextColumn::make('courier.name')->label('Mensajero')->placeholder('Sin asignar')->toggleable()
                    ->description(fn (SupplierDispatch $record) => $record->courier_sent_at !== null ? 'Guía enviada '.$record->courier_sent_at->timezone('America/Bogota')->format('d/m g:i a') : null),
                TextColumn::make('status')->label('Estado')->badge()->sortable()->tooltip(fn (SupplierDispatch $record) => $record->last_note),
                TextColumn::make('amount_to_collect')->label('Cobra al cliente')->alignEnd()->weight(FontWeight::SemiBold)
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->summarize($sum('Total', fn ($rows) => $rows->sum('amount_to_collect'))),
                TextColumn::make('products_cost')->label('Costo')->alignEnd()->visible($costs)
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state)),
                TextColumn::make('delivery_fee')->label('Domicilio')->alignEnd()
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->description(fn (SupplierDispatch $record) => $record->deliveryFeeSourceLabel())
                    ->tooltip(fn (SupplierDispatch $record) => 'Envío del cliente '.Fields::cop($record->shipping_charged).' − domicilio '.Fields::cop($record->delivery_fee).' = '.Fields::cop($record->shippingDifference())),
                TextColumn::make('profit')->label('Ganancia')->alignEnd()->visible($costs)->weight(FontWeight::Bold)
                    ->state(fn (SupplierDispatch $record) => $record->profit())
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->color(fn ($state) => (int) $state < 0 ? 'danger' : 'success')
                    ->summarize($sum('Total', fn ($rows) => $rows->sum(fn (SupplierDispatch $row) => $row->profit()))),
                TextColumn::make('settled_at')->label('Pagado por el proveedor')->placeholder('—')
                    ->state(fn (SupplierDispatch $record) => match (true) {
                        $record->settled_at !== null => 'Pagado el '.$record->settled_at->timezone('America/Bogota')->format('d/m/Y'),
                        $record->payment_reported_at !== null => 'Reportó pago · confirmar',
                        $record->awaitsSettlement() => 'Debe '.Fields::cop($record->amountForIcomez()),
                        default => null,
                    })
                    ->badge()->color(fn (SupplierDispatch $record) => match (true) {
                        $record->settled_at !== null => 'success',
                        $record->payment_reported_at !== null => 'info',
                        default => 'warning',
                    })
                    ->description(fn (SupplierDispatch $record) => $record->settlement_reference ?? $record->payment_report_note),
            ])
            ->filters([
                SelectFilter::make('supplier_id')->label('Proveedor')->searchable()
                    ->options(fn () => Supplier::query()->whereNotNull('dispatch_payment_methods')->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('status')->label('Estado')->options(SupplierDispatchStatus::class)->multiple(),
            ])
            ->recordActions([
                Action::make('whatsappCourier')->label('WhatsApp mensajero')->icon(Heroicon::OutlinedTruck)->color('success')
                    ->url(fn (SupplierDispatch $record) => app(SupplierDispatches::class)->courierWhatsappLink($record), shouldOpenInNewTab: true)
                    ->visible(fn (SupplierDispatch $record) => $record->status->isOpen() && $record->courier !== null && app(SupplierDispatches::class)->courierWhatsappLink($record) !== null),
                Action::make('courier')->label('Mensajero')->icon(Heroicon::OutlinedUserPlus)->color('gray')
                    ->visible(fn (SupplierDispatch $record) => $record->status->isOpen() && (auth()->user()?->can('orders.logistics') ?? false))
                    ->modalHeading(fn (SupplierDispatch $record) => "Mensajero de la guía {$record->code}")
                    ->modalDescription('Elige uno de los mensajeros del proveedor o crea uno nuevo con su celular. Luego envíale la guía con «WhatsApp mensajero».')
                    ->fillForm(fn (SupplierDispatch $record) => ['courier' => $record->courier_contact_id !== null ? 'c:'.$record->courier_contact_id : null])
                    ->schema(fn (SupplierDispatch $record) => [
                        Select::make('courier')->label('Mensajero')->native(false)->placeholder('Sin asignar')
                            ->options(fn () => array_filter([
                                'Mensajeros del proveedor' => SupplierDispatches::courierOptions($record->supplier)['supplier'],
                                'Mensajeros de IComez' => SupplierDispatches::courierOptions($record->supplier)['icomez'],
                            ])),
                        TextInput::make('new_name')->label('…o crea uno nuevo: nombre')->maxLength(120),
                        TextInput::make('new_phone')->label('Celular (WhatsApp)')->tel()->maxLength(20)->requiredWith('new_name'),
                    ])
                    ->action(function (SupplierDispatch $record, array $data): void {
                        $service = app(SupplierDispatches::class);

                        try {
                            $courierId = filled($data['new_name'] ?? null)
                                ? $service->addCourier($record->supplier, $data['new_name'], $data['new_phone'] ?? null)->id
                                : $service->courierFromChoice($record->supplier, $data['courier'] ?? null);
                            $service->assignCourier($record, $courierId, self::user());
                        } catch (OrderRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        $record->load('courier');
                        Notification::make()->success()->title($record->courier !== null ? "Guía {$record->code}: mensajero {$record->courier->name}" : "Guía {$record->code}: sin mensajero")->send();
                    }),
                Action::make('whatsapp')->label('WhatsApp proveedor')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')
                    ->url(fn (SupplierDispatch $record) => app(SupplierDispatches::class)->whatsappLink($record), shouldOpenInNewTab: true)
                    ->visible(fn (SupplierDispatch $record) => $record->status->isOpen() && SupplierDispatches::supplierPhone($record->supplier) !== null),
                Action::make('move')->label('Cambiar estado')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                    ->visible(fn (SupplierDispatch $record) => $record->nextStates() !== [] && (auth()->user()?->can('orders.logistics') ?? false))
                    ->schema(fn (SupplierDispatch $record) => [
                        Select::make('status')->label('Nuevo estado')->required()->native(false)
                            ->options(collect($record->nextStates())->mapWithKeys(fn (SupplierDispatchStatus $state) => [$state->value => $state->getLabel()])->all()),
                        Textarea::make('note')->label('Nota')->rows(2)->maxLength(490)
                            ->helperText('Obligatoria para novedad, devolución, sin existencia o cancelar. Novedad antes de salir: no contesta, dirección por confirmar, zona de riesgo…'),
                    ])
                    ->action(function (SupplierDispatch $record, array $data): void {
                        try {
                            app(SupplierDispatches::class)->transition($record, SupplierDispatchStatus::from($data['status']), self::user(), $data['note'] ?? null);
                        } catch (OrderRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title("Guía {$record->code}: {$record->status->getLabel()}")->send();
                    }),
                Action::make('fee')->label('Corregir domicilio')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (SupplierDispatch $record) => $record->settled_at === null
                        && ! in_array($record->status, [SupplierDispatchStatus::Cancelled, SupplierDispatchStatus::Returned], true)
                        && (auth()->user()?->can('orders.logistics') ?? false))
                    ->modalDescription(fn (SupplierDispatch $record) => 'Hoy: '.Fields::cop($record->delivery_fee).' ('.mb_strtolower($record->deliveryFeeSourceLabel()).'). Solo cambia esta guía; la tarifa del proveedor sigue igual.')
                    ->fillForm(fn (SupplierDispatch $record) => ['fee' => $record->delivery_fee])
                    ->schema([
                        Fields::money('fee', 'Domicilio de esta guía')->required(),
                        Textarea::make('note')->label('Motivo')->required()->rows(2)->maxLength(490)
                            ->placeholder('Ej.: barrio fuera de su zona, lo acordamos por WhatsApp.'),
                    ])
                    ->action(function (SupplierDispatch $record, array $data): void {
                        try {
                            app(SupplierDispatches::class)->changeDeliveryFee($record, (int) $data['fee'], self::user(), $data['note'] ?? null);
                        } catch (OrderRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title("Guía {$record->code}: domicilio ".Fields::cop($record->delivery_fee))->send();
                    }),
                Action::make('print')->label('Imprimir')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (SupplierDispatch $record) => route('dispatches.print', $record), shouldOpenInNewTab: true),
                Action::make('history')->label('Historial')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->modalHeading(fn (SupplierDispatch $record) => "Guía {$record->code}")
                    ->modalContent(fn (SupplierDispatch $record) => view('filament.supplier-dispatch-detail', ['dispatch' => $record, 'canSeeCosts' => auth()->user()?->can('offers.view_costs') ?? false]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Cerrar'),
            ])
            ->toolbarActions([
                BulkAction::make('settle')->label('Pagadas por el proveedor')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn () => auth()->user()?->can('payments.approve') ?? false)
                    ->modalDescription('El proveedor te transfirió lo recaudado de las guías entregadas. Se aprueba el pago de cada pedido y se completa solo.')
                    ->schema([TextInput::make('reference')->label('Referencia de la transferencia o Nequi')->maxLength(120)
                        ->helperText('Vacía = se usa la observación que dejó el proveedor al reportar el pago.')])
                    ->action(function (Collection $records, array $data): void {
                        try {
                            $settled = app(SupplierDispatches::class)->settle($records->whereInstanceOf(SupplierDispatch::class), self::user(), $data['reference'] ?? null);
                        } catch (OrderRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title($settled === 1 ? '1 guía pagada' : "{$settled} guías pagadas")
                            ->body($settled === 0 ? 'Solo se marcan las guías entregadas que aún no estaban pagadas.' : null)->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('export')->label('Exportar a Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->action(fn (Collection $records) => self::export($records->whereInstanceOf(SupplierDispatch::class))),
            ])
            ->emptyStateHeading('Aún no hay guías')
            ->emptyStateDescription('Se crean solas cuando un pedido se paga con un método que el proveedor despacha él mismo (ficha del proveedor › Despacho propio).');
    }

    /** @param iterable<SupplierDispatch> $records */
    public static function export(iterable $records): StreamedResponse
    {
        $costs = auth()->user()?->can('offers.view_costs') ?? false;
        $rows = (function () use ($records, $costs) {
            foreach ($records as $record) {
                yield [
                    $record->code, $record->order->code, $record->created_at->timezone('America/Bogota')->format('Y-m-d'),
                    $record->supplier->name, $record->status->getLabel(), $record->payment_method->getLabel(),
                    $record->city, $record->customer_name, $record->address.($record->neighborhood ? ', '.$record->neighborhood : ''),
                    collect($record->items)->map(fn (array $item) => "{$item['reference']} x{$item['quantity']}")->implode(' | '),
                    $record->amount_to_collect, $costs ? $record->products_cost : null, $record->delivery_fee, $costs ? $record->profit() : null,
                    $record->settled_at?->timezone('America/Bogota')->format('Y-m-d'), $record->settlement_reference,
                ];
            }
        })();

        return Spreadsheet::download('guias-proveedores', ['Guía', 'Pedido', 'Fecha', 'Proveedor', 'Estado', 'Pago', 'Ciudad', 'Cliente', 'Dirección', 'Productos', 'Cobra', 'Costo', 'Domicilio', 'Ganancia', 'Pagado el', 'Referencia'], $rows);
    }

    public static function getPages(): array
    {
        return ['index' => ListSupplierDispatches::route('/')];
    }

    private static function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
