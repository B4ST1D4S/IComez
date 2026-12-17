<?php

namespace App\Filament\Resources\Sellers;

use App\Domain\Sellers\SellerReferrals;
use App\Enums\CommissionStatus;
use App\Enums\OrderStatus;
use App\Filament\Resources\SellerCommissions\SellerCommissionResource;
use App\Filament\Resources\Sellers\Pages\ListSellers;
use App\Filament\Support\Fields;
use App\Models\SellerCommission;
use App\Models\User;
use App\Support\CurrentOrganization;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Vendedores (ADR-017): su enlace, su % de comisión y cómo van (visitas que traen,
 * pedidos, ventas concretadas y comisión por pagar). Los usuarios vendedores se crean
 * en «Usuarios» o al aprobar una solicitud.
 */
class SellerResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'vendedor';

    protected static ?string $pluralModelLabel = 'vendedores';

    protected static ?string $navigationLabel = 'Vendedores';

    protected static ?string $slug = 'vendedores';

    protected static ?int $navigationSort = 5;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return ($user?->can('commissions.manage') ?? false) || ($user?->can('users.manage') ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can('commissions.manage') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** @return Builder<User> */
    public static function getEloquentQuery(): Builder
    {
        $since = now()->subDays(30);

        return User::query()
            ->role('seller')
            ->where('organization_id', app(CurrentOrganization::class)->id())
            ->withCount([
                'storeVisits as visits_30d' => fn (Builder $query) => $query->where('visited_on', '>=', $since->toDateString()),
                'sellerOrders as orders_30d' => fn (Builder $query) => $query->where('placed_at', '>=', $since)->where('status', '!=', OrderStatus::Cancelled->value),
            ])
            ->withSum(['sellerOrders as revenue_30d' => fn (Builder $query) => $query->where('completed_at', '>=', $since)->where('status', OrderStatus::Completed->value)], 'total')
            ->withSum(['commissions as commission_due' => fn (Builder $query) => $query->where('status', CommissionStatus::Earned->value)], 'amount');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Fields::percent('commission_rate', '% de comisión propio')
                ->helperText('Vacío = el % general de Configuración comercial. Aplica a pedidos nuevos.'),
            TextInput::make('referral_code')->label('Código del enlace')->required()->maxLength(24)
                ->regex('/^[a-z0-9-]{3,24}$/')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('organization_id', app(CurrentOrganization::class)->id()))
                ->helperText('Minúsculas, números y guiones. Si lo cambias, el enlace anterior deja de funcionar.')
                ->validationMessages(['regex' => 'Usa de 3 a 24 letras minúsculas, números o guiones.']),
        ]);
    }

    public static function table(Table $table): Table
    {
        $referrals = app(SellerReferrals::class);

        return $table
            ->defaultSort('revenue_30d', 'desc')
            ->columns([
                TextColumn::make('name')->label('Vendedor')->weight(FontWeight::SemiBold)->searchable(['name', 'email'])
                    ->description(fn (User $record) => $record->email),
                TextColumn::make('link')->label('Enlace')
                    ->state(fn (User $record) => $referrals->link($record))
                    ->copyable()->copyMessage('Enlace copiado')
                    ->icon(Heroicon::OutlinedLink)->color('primary')->limit(36),
                TextColumn::make('commission_rate')->label('Comisión')->alignCenter()
                    ->state(fn (User $record) => $referrals->rateFor($record))
                    ->formatStateUsing(fn (?string $state) => $state === null ? null : rtrim(rtrim($state, '0'), '.').' %')
                    ->description(fn (User $record) => $record->commission_rate === null ? 'general' : 'propia')
                    ->placeholder('Sin definir')->color(fn (?string $state) => $state === null ? 'warning' : null),
                TextColumn::make('visits_30d')->label('Visitas 30 d')->numeric()->alignEnd()->sortable(),
                TextColumn::make('orders_30d')->label('Pedidos 30 d')->numeric()->alignEnd()->sortable(),
                TextColumn::make('revenue_30d')->label('Ventas concretadas 30 d')->alignEnd()->sortable()->weight(FontWeight::Bold)
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))->placeholder('$0'),
                TextColumn::make('commission_due')->label('Por pagar')->alignEnd()->sortable()
                    ->formatStateUsing(fn ($state) => Fields::cop((int) $state))->placeholder('$0')
                    ->color(fn ($state) => (int) $state > 0 ? 'warning' : null),
                TextColumn::make('is_active')->label('Estado')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Activo' : 'Inactivo')->color(fn (bool $state) => $state ? 'success' : 'gray'),
                // Datos que el vendedor completa al ingresar por primera vez («Mis datos»).
                TextColumn::make('document_number')->label('Documento')->searchable()->placeholder('Sin completar')
                    ->description(fn (User $record) => $record->document_type?->getLabel())->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')->label('Celular')->placeholder('—')
                    ->description(fn (User $record) => $record->phone_secondary !== null ? "Adicional: {$record->phone_secondary}" : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('address')->label('Dirección')->placeholder('—')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make()->label('Comisión y enlace')->modalWidth('md')
                    ->using(fn (User $record, array $data) => app(SellerReferrals::class)->updateSettings($record, $data['commission_rate'] ?? null, (string) $data['referral_code'])),
                Action::make('recalculateCommissions')->label('Recalcular comisiones')->icon(Heroicon::OutlinedArrowPath)->color('warning')
                    ->visible(fn () => auth()->user()?->can('commissions.manage') ?? false)
                    ->modalHeading(fn (User $record) => 'Recalcular comisiones de '.$record->name)
                    ->modalDescription('Aplica su % actual (o el general si no tiene propio) a sus comisiones «Pedido en curso» y «Por pagar». Las pagadas y anuladas nunca se tocan.')
                    ->schema(fn (User $record) => SellerCommissionResource::recalculateSchema(self::unpaidCommissions($record)))
                    ->modalSubmitActionLabel('Recalcular')
                    ->action(fn (User $record, array $data) => SellerCommissionResource::runRecalculation(self::unpaidCommissions($record), $data)),
            ])
            ->emptyStateHeading('Aún no hay vendedores')
            ->emptyStateDescription('Aprueba solicitudes en «Solicitudes de vendedores» o crea usuarios con el rol Vendedor.');
    }

    /**
     * Comisiones del vendedor que aún se pueden recalcular.
     *
     * @return EloquentCollection<int, SellerCommission>
     */
    private static function unpaidCommissions(User $seller): EloquentCollection
    {
        return SellerCommission::query()->with(['order', 'seller'])
            ->where('seller_id', $seller->id)
            ->whereIn('status', [CommissionStatus::Pending->value, CommissionStatus::Earned->value])
            ->get();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSellers::route('/'),
        ];
    }
}
