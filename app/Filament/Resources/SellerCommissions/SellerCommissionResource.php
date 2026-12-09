<?php

namespace App\Filament\Resources\SellerCommissions;

use App\Domain\Orders\OrderRuleException;
use App\Domain\Sellers\SellerCommissions;
use App\Domain\Sellers\SellerReferrals;
use App\Enums\CommissionStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\SellerCommissions\Pages\ListSellerCommissions;
use App\Filament\Support\Fields;
use App\Models\SellerCommission;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Spreadsheet;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Comisiones de vendedores (ADR-017). Se crean y causan solas con el pedido; aquí solo
 * se consultan, se exportan y se marcan como pagadas.
 */
class SellerCommissionResource extends Resource
{
    protected static ?string $model = SellerCommission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'comisión';

    protected static ?string $pluralModelLabel = 'comisiones';

    protected static ?string $navigationLabel = 'Comisiones';

    protected static ?string $slug = 'comisiones';

    protected static ?int $navigationSort = 6;

    public static function getNavigationBadge(): ?string
    {
        $count = SellerCommission::query()->where('status', CommissionStatus::Earned->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Comisiones por pagar';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'seller', 'payer']))
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('seller.name')->label('Vendedor')->weight(FontWeight::SemiBold)->searchable()
                    ->description(fn (SellerCommission $record) => $record->seller->referral_code),
                TextColumn::make('order.code')->label('Pedido')->searchable()
                    ->description(fn (SellerCommission $record) => $record->order->placed_at->timezone('America/Bogota')->format('d/m/Y').' · '.$record->order->status->getLabel())
                    ->url(fn (SellerCommission $record) => OrderResource::getUrl('view', ['record' => $record->order])),
                TextColumn::make('base_amount')->label('Base')->alignEnd()
                    ->state(fn (SellerCommission $record) => $record->status === CommissionStatus::Pending ? max(0, $record->order->subtotal - $record->order->discount_total) : $record->base_amount)
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->description(fn (SellerCommission $record) => $record->status === CommissionStatus::Pending ? 'estimada' : null),
                TextColumn::make('rate')->label('%')->alignCenter()
                    ->formatStateUsing(fn (?string $state) => $state === null ? null : rtrim(rtrim($state, '0'), '.').' %')
                    ->placeholder('Sin %'),
                TextColumn::make('amount')->label('Comisión')->alignEnd()->weight(FontWeight::Bold)
                    ->state(fn (SellerCommission $record) => $record->status === CommissionStatus::Pending
                        ? SellerCommissions::amount(max(0, $record->order->subtotal - $record->order->discount_total), $record->rate ?? app(SellerReferrals::class)->rateFor($record->seller))
                        : $record->amount)
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => Fields::cop((int) $state))),
                TextColumn::make('status')->label('Estado')->badge()->sortable(),
                TextColumn::make('paid_at')->label('Pago')->date('d/m/Y')->placeholder('—')
                    ->description(fn (SellerCommission $record) => $record->payment_reference),
            ])
            ->filters([
                SelectFilter::make('seller_id')->label('Vendedor')->searchable()
                    ->options(fn () => User::role('seller')->where('organization_id', app(CurrentOrganization::class)->id())->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('status')->label('Estado')->options(CommissionStatus::class)->multiple(),
            ])
            ->toolbarActions([
                BulkAction::make('markPaid')->label('Marcar como pagadas')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->modalDescription('Solo se pagan las comisiones «Por pagar» (pedidos completados). Escribe la referencia de la transferencia o Nequi.')
                    ->schema([TextInput::make('reference')->label('Referencia del pago')->maxLength(120)])
                    ->action(function (Collection $records, array $data): void {
                        $user = auth()->user();

                        if (! $user instanceof User) {
                            abort(403);
                        }

                        try {
                            $paid = app(SellerCommissions::class)->markPaid($records->whereInstanceOf(SellerCommission::class), $user, $data['reference'] ?? null);
                        } catch (OrderRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title("{$paid} comisiones marcadas como pagadas")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('export')->label('Exportar a Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->action(fn (Collection $records) => self::export($records->whereInstanceOf(SellerCommission::class))),
            ])
            ->emptyStateHeading('Aún no hay comisiones')
            ->emptyStateDescription('Nacen solas cuando un pedido llega por el enlace de un vendedor o se le asigna en el pedido.');
    }

    /** @param iterable<SellerCommission> $records */
    public static function export(iterable $records): StreamedResponse
    {
        $rows = (function () use ($records) {
            foreach ($records as $record) {
                yield [
                    $record->seller->name,
                    $record->order->code,
                    $record->order->placed_at->timezone('America/Bogota')->format('Y-m-d'),
                    $record->order->status->getLabel(),
                    $record->base_amount,
                    $record->rate,
                    $record->amount,
                    $record->status->getLabel(),
                    $record->paid_at?->timezone('America/Bogota')->format('Y-m-d'),
                    $record->payment_reference,
                ];
            }
        })();

        return Spreadsheet::download('comisiones', ['Vendedor', 'Pedido', 'Fecha', 'Estado del pedido', 'Base', '%', 'Comisión', 'Estado', 'Pagada el', 'Referencia'], $rows);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSellerCommissions::route('/'),
        ];
    }
}
