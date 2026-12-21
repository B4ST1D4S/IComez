<?php

namespace App\Filament\Resources\CustomerBonuses;

use App\Domain\Bonuses\CustomerBonuses;
use App\Domain\Orders\OrderRuleException;
use App\Enums\BonusStatus;
use App\Filament\Resources\CustomerBonuses\Pages\ManageCustomerBonuses;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\Fields;
use App\Models\CustomerBonus;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Bonos de descuento de clientes (D-55): lista, estado y anulación. Se crean desde Clientes.
 */
class CustomerBonusResource extends Resource
{
    protected static ?string $model = CustomerBonus::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'bono';

    protected static ?string $pluralModelLabel = 'bonos';

    protected static ?string $slug = 'bonos';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'order', 'creator']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->fontFamily('mono')->size('sm')->searchable(),
                TextColumn::make('customer.name')->label('Cliente')->weight('medium')
                    ->description(fn (CustomerBonus $record) => $record->customer->phone)
                    ->searchable(['name', 'phone', 'code']),
                TextColumn::make('amount')->label('Valor')->alignEnd()->formatStateUsing(fn ($state) => Fields::cop((int) $state))->sortable(),
                TextColumn::make('min_purchase')->label('Compra mínima')->alignEnd()->formatStateUsing(fn ($state) => Fields::cop($state === null ? null : (int) $state))->placeholder('Sin mínimo'),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (CustomerBonus $record) => $record->displayStatus())
                    ->color(fn (CustomerBonus $record) => $record->isExpired() ? 'gray' : $record->status->getColor()),
                TextColumn::make('expires_at')->label('Vence')->date('d/m/Y')->placeholder('Sin vencimiento')->sortable(),
                TextColumn::make('order.code')->label('Pedido')->fontFamily('mono')->size('sm')->placeholder('—')
                    ->url(fn (CustomerBonus $record) => $record->order ? OrderResource::getUrl('index', ['search' => $record->order->code]) : null),
                TextColumn::make('reason')->label('Motivo')->limit(40)->placeholder('—')
                    ->description(fn (CustomerBonus $record) => $record->creator?->name),
                TextColumn::make('created_at')->label('Entregado')->date('d/m/Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(BonusStatus::class),
            ])
            ->recordActions([
                Action::make('cancel')->label('Anular')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (CustomerBonus $record) => $record->status === BonusStatus::Available && (auth()->user()?->can('bonuses.manage') ?? false))
                    ->requiresConfirmation()
                    ->modalDescription('El cliente ya no podrá usar este bono. No se puede deshacer.')
                    ->action(function (CustomerBonus $record): void {
                        $user = auth()->user();

                        try {
                            app(CustomerBonuses::class)->cancel($record, $user instanceof User ? $user : throw new OrderRuleException('Inicia sesión de nuevo.'));
                        } catch (OrderRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('Bono anulado')->send();
                    }),
            ])
            ->emptyStateHeading('Aún no hay bonos')
            ->emptyStateDescription('Entra a Clientes, pestaña «Registrados en la tienda», y usa «Dar bono».')
            ->emptyStateIcon(Heroicon::OutlinedGift);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCustomerBonuses::route('/'),
        ];
    }
}
