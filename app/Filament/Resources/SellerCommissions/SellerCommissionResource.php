<?php

namespace App\Filament\Resources\SellerCommissions;

use App\Domain\Orders\OrderRuleException;
use App\Domain\Sellers\CommissionLiquidation;
use App\Domain\Sellers\SellerCommissions;
use App\Enums\CommissionBasis;
use App\Enums\CommissionStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\SellerCommissions\Pages\ListSellerCommissions;
use App\Filament\Support\Fields;
use App\Models\SellerCommission;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Spreadsheet;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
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
                    // La base sobre la ganancia deja ver costos: solo quien puede ver costos la ve.
                    ->state(fn (SellerCommission $record) => self::canSeeBase($record) ? self::estimate($record)['base'] : null)
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->placeholder('Reservada')
                    ->description(fn (SellerCommission $record) => ($record->basis === CommissionBasis::Profit ? 'ganancia' : 'venta').($record->status === CommissionStatus::Pending ? ' · estimada' : '')),
                TextColumn::make('rate')->label('%')->alignCenter()
                    ->formatStateUsing(fn (?string $state) => $state === null ? null : rtrim(rtrim($state, '0'), '.').' %')
                    ->placeholder('Sin %'),
                TextColumn::make('amount')->label('Comisión')->alignEnd()->weight(FontWeight::Bold)
                    ->state(fn (SellerCommission $record) => self::estimate($record)['amount'])
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => Fields::cop((int) $state))),
                TextColumn::make('status')->label('Estado')->badge()->sortable()->tooltip(fn (SellerCommission $record) => $record->note),
                TextColumn::make('paid_at')->label('Pago')->date('d/m/Y')->placeholder('—')
                    ->description(fn (SellerCommission $record) => $record->payment_reference),
            ])
            ->filters([
                SelectFilter::make('seller_id')->label('Vendedor')->searchable()
                    ->options(fn () => User::role('seller')->where('organization_id', app(CurrentOrganization::class)->id())->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('status')->label('Estado')->options(CommissionStatus::class)->multiple(),
            ])
            ->recordActions([
                Action::make('breakdown')->label('Liquidación')->icon(Heroicon::OutlinedCalculator)->color('gray')
                    ->visible(fn (SellerCommission $record) => $record->basis === CommissionBasis::Profit && self::canSeeBase($record))
                    ->modalHeading(fn (SellerCommission $record) => 'Liquidación del pedido '.$record->order->code)
                    ->modalContent(fn (SellerCommission $record) => view('filament.commission-breakdown', [
                        'breakdown' => $record->status === CommissionStatus::Pending
                            ? app(CommissionLiquidation::class)->liquidate($record->order, $record->basis)['breakdown']
                            : ($record->breakdown ?? []),
                        'estimate' => self::estimate($record),
                        'rate' => $record->rate,
                        'pending' => $record->status === CommissionStatus::Pending,
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Cerrar'),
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
                BulkAction::make('recalculate')->label('Recalcular comisiones')->icon(Heroicon::OutlinedArrowPath)->color('warning')
                    ->visible(fn () => auth()->user()?->can('commissions.manage') ?? false)
                    ->modalHeading('Recalcular comisiones seleccionadas')
                    ->modalDescription('Aplica el % actual de cada vendedor (o el general). Solo cambian las «Pedido en curso» y «Por pagar»; las pagadas y anuladas nunca se tocan.')
                    ->schema(fn (Collection $records) => self::recalculateSchema($records->whereInstanceOf(SellerCommission::class)))
                    ->modalSubmitActionLabel('Recalcular')
                    ->action(fn (Collection $records, array $data) => self::runRecalculation($records->whereInstanceOf(SellerCommission::class), $data))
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
                    $record->basis->getLabel(),
                    self::canSeeBase($record) ? $record->base_amount : null,
                    $record->rate,
                    $record->amount,
                    $record->status->getLabel(),
                    $record->paid_at?->timezone('America/Bogota')->format('Y-m-d'),
                    $record->payment_reference,
                ];
            }
        })();

        return Spreadsheet::download('comisiones', ['Vendedor', 'Pedido', 'Fecha', 'Estado del pedido', 'Comisión sobre', 'Base', '%', 'Comisión', 'Estado', 'Pagada el', 'Referencia'], $rows);
    }

    /**
     * Formulario del recálculo: base actual opcional y vista previa que se actualiza sola.
     *
     * @param  iterable<SellerCommission>  $commissions
     * @return array<int, Component>
     */
    public static function recalculateSchema(iterable $commissions): array
    {
        $commissions = collect($commissions)->filter(fn (SellerCommission $commission) => SellerCommissions::isRecalculable($commission))->values();

        return [
            Toggle::make('use_current_basis')->label('Usar también la base actual de Configuración comercial')
                ->helperText('Apagado: cada comisión conserva su base (venta o ganancia) y solo cambia el %.')
                ->live(),
            Text::make(function (Get $get) use ($commissions): string {
                $preview = app(SellerCommissions::class)->previewRecalculation($commissions, (bool) $get('use_current_basis'));

                return $preview['count'] === 0
                    ? 'No hay comisiones sin pagar para recalcular.'
                    : "{$preview['count']} comisiones sin pagar · {$preview['changed']} cambian · total ".Fields::cop($preview['before']).' → '.Fields::cop($preview['after']);
            })->weight(FontWeight::SemiBold),
        ];
    }

    /**
     * @param  iterable<SellerCommission>  $commissions
     * @param  array<string, mixed>  $data
     */
    public static function runRecalculation(iterable $commissions, array $data): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $result = app(SellerCommissions::class)->recalculate($commissions, $user, (bool) ($data['use_current_basis'] ?? false));
        } catch (OrderRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()
            ->title($result['changed'] === 0 ? 'No había nada que cambiar' : "{$result['changed']} comisiones recalculadas")
            ->body($result['changed'] === 0 ? null : 'Total '.Fields::cop($result['before']).' → '.Fields::cop($result['after']).'. Cada una quedó con su nota.')
            ->send();
    }

    /** @var array<string, array{base: int, amount: int}> */
    private static array $estimates = [];

    /**
     * Base y comisión (estimadas si el pedido sigue en curso), una sola vez por fila.
     *
     * @return array{base: int, amount: int}
     */
    private static function estimate(SellerCommission $record): array
    {
        return self::$estimates[$record->id.'-'.$record->status->value.'-'.$record->updated_at?->getTimestamp()] ??= app(SellerCommissions::class)->estimate($record);
    }

    /** La base sobre la ganancia revela costos: exige permiso de ver costos. */
    private static function canSeeBase(SellerCommission $record): bool
    {
        return $record->basis === CommissionBasis::Sale || (auth()->user()?->can('offers.view_costs') ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSellerCommissions::route('/'),
        ];
    }
}
