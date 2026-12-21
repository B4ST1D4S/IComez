<?php

namespace App\Filament\Resources\Customers;

use App\Domain\Bonuses\CustomerBonuses;
use App\Domain\Orders\OrderRuleException;
use App\Filament\Resources\CustomerBonuses\CustomerBonusResource;
use App\Filament\Resources\Customers\Pages\ManageCustomers;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\Fields;
use App\Models\Customer;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Clientes (CRM básico, sección 14). Datos personales protegidos por la Ley 1581:
 * se ven con orders.view. El celular identifica al cliente y no se edita aquí.
 */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $slug = 'clientes';

    protected static ?int $navigationSort = 2;

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code', 'phone', 'email'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 3])->components([
            TextInput::make('name')->label('Nombre')->required()->maxLength(120),
            TextInput::make('email')->label('Correo')->email()->maxLength(160),
            TextInput::make('document_number')->label('Documento')->maxLength(20),
            Textarea::make('notes')->label('Notas')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('orders')->withSum(['orders as completed_total' => fn (Builder $q) => $q->where('status', 'completed')], 'total')
                ->withExists('user as has_account')
                ->withCount(['bonuses as usable_bonuses_count' => fn (Builder $q) => $q->scopes(['usable'])]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->fontFamily('mono')->size('sm')->searchable(),
                TextColumn::make('name')->label('Nombre')->searchable()->weight('medium')
                    ->description(fn (Customer $record) => $record->email),
                TextColumn::make('phone')->label('Celular')->searchable()
                    ->url(fn (Customer $record) => 'https://wa.me/'.$record->phone, shouldOpenInNewTab: true),
                IconColumn::make('has_account')->label('Cuenta')->boolean()->alignCenter()
                    ->tooltip(fn (Customer $record) => $record->getAttribute('has_account') ? 'Registrado en la tienda' : 'Solo ha pedido, sin cuenta'),
                IconColumn::make('marketing_consent_at')->label('Novedades')->alignCenter()
                    ->state(fn (Customer $record) => $record->marketing_consent_at !== null)->boolean()
                    ->tooltip(fn (Customer $record) => $record->marketing_consent_at ? 'Acepta recibir novedades desde el '.$record->marketing_consent_at->format('d/m/Y') : 'No aceptó recibir novedades'),
                TextColumn::make('usable_bonuses_count')->label('Bonos')->alignCenter()->badge()->color('success')
                    ->formatStateUsing(fn ($state) => (int) $state > 0 ? (string) $state : null)->placeholder('—')
                    ->url(fn (Customer $record) => CustomerBonusResource::getUrl('index', ['search' => $record->code])),
                TextColumn::make('orders_count')->label('Pedidos')->numeric()->alignEnd()->sortable(),
                TextColumn::make('completed_total')->label('Compras completadas')->alignEnd()->formatStateUsing(fn ($state) => Fields::cop($state === null ? null : (int) $state))->placeholder('$0'),
                TextColumn::make('created_at')->label('Desde')->date('d/m/Y')->sortable(),
            ])
            ->recordActions([
                Action::make('giveBonus')->label('Dar bono')->icon(Heroicon::OutlinedGift)->color('success')
                    ->visible(fn (Customer $record) => (bool) $record->getAttribute('has_account') && self::canManageBonuses())
                    ->modalHeading(fn (Customer $record) => 'Bono para '.$record->name)
                    ->modalSubmitActionLabel('Dar bono')
                    ->schema(self::bonusForm())
                    ->action(fn (Customer $record, array $data) => self::giveBonus(new Collection([$record]), $data)),
                Action::make('orders')->label('Pedidos')->icon(Heroicon::OutlinedShoppingCart)->color('gray')
                    ->url(fn (Customer $record) => OrderResource::getUrl('index', ['search' => $record->phone, 'filters' => ['open' => ['isActive' => false]]])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('giveBonus')->label('Dar bono')->icon(Heroicon::OutlinedGift)->color('success')
                    ->visible(fn () => self::canManageBonuses())
                    ->modalHeading('Bono para los clientes elegidos')
                    ->modalDescription('Solo lo reciben los que tienen cuenta en la tienda; lo verán al pagar con su sesión iniciada.')
                    ->modalSubmitActionLabel('Dar bono')
                    ->schema(self::bonusForm())
                    ->action(fn (Collection $records, array $data) => self::giveBonus($records->whereInstanceOf(Customer::class), $data))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function canManageBonuses(): bool
    {
        return auth()->user()?->can('bonuses.manage') ?? false;
    }

    /** @return array<int, Component|Field> */
    public static function bonusForm(): array
    {
        return [
            Fields::money('amount', 'Valor del bono')->required()->minValue(1_000)->maxValue(CustomerBonuses::MAX_AMOUNT)
                ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Se descuenta de los productos (no del envío) en su próxima compra en la tienda con la sesión iniciada. Uno por pedido.'),
            Fields::money('min_purchase', 'Compra mínima')->placeholder('Sin mínimo'),
            DatePicker::make('expires_at')->label('Vence')->native(false)->displayFormat('d/m/Y')->minDate(today())->default(today()->addDays(30))->placeholder('Sin vencimiento'),
            TextInput::make('reason')->label('Motivo')->maxLength(120)->placeholder('Ej.: cliente frecuente, cumpleaños, compensación'),
        ];
    }

    /**
     * @param  Collection<int, Customer>  $customers
     * @param  array<string, mixed>  $data
     */
    public static function giveBonus(Collection $customers, array $data): void
    {
        try {
            $created = app(CustomerBonuses::class)->grant(
                $customers,
                (int) $data['amount'],
                filled($data['min_purchase'] ?? null) ? (int) $data['min_purchase'] : null,
                filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->endOfDay() : null,
                $data['reason'] ?? null,
                auth()->user() instanceof User ? auth()->user() : null,
            );
        } catch (OrderRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        $skipped = $customers->count() - $created;

        Notification::make()->success()
            ->title($created === 1 ? 'Bono entregado' : "{$created} bonos entregados")
            ->body($skipped > 0 ? "{$skipped} sin cuenta en la tienda no lo recibieron." : 'Lo verán al pagar en la tienda.')
            ->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCustomers::route('/'),
        ];
    }
}
