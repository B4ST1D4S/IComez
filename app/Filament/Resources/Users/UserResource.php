<?php

namespace App\Filament\Resources\Users;

use App\Domain\Access\AccessRuleException;
use App\Domain\Access\AccountCredentials;
use App\Domain\Access\Actions\CreateUserAccount;
use App\Domain\Access\Actions\UpdateUserAccess;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Supplier;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Permissions;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Usuarios de IComez (ADR-011): personal con acceso al panel y usuarios de portal
 * (proveedores, vendedores, clientes). Las contraseñas se generan y se muestran una vez.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?string $slug = 'usuarios';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('organization_id', app(CurrentOrganization::class)->id());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['roles', 'supplier']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->weight('medium')->description(fn (User $record) => $record->email),
                // Una persona puede tener varios roles (D-63): una etiqueta por rol.
                TextColumn::make('role')->label('Roles')->badge()
                    ->state(fn (User $record) => array_map(Permissions::roleLabel(...), $record->roleNames()))
                    ->color(fn (string $state) => in_array($state, self::staffLabels(), true) ? 'primary' : 'gray')
                    ->description(fn (User $record) => $record->supplier?->name),
                TextColumn::make('phone')->label('Celular')->placeholder('—'),
                IconColumn::make('is_active')->label('Activo')->boolean(),
                TextColumn::make('last_login_at')->label('Último ingreso')->since()->placeholder('Nunca'),
            ])
            ->filters([
                SelectFilter::make('roles')->label('Rol')->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => Permissions::roleLabel($record->name)),
            ])
            ->headerActions([
                self::createAction(),
            ])
            ->recordActions([
                self::editAccessAction(),
                self::resetPasswordAction(),
            ]);
    }

    private static function createAction(): Action
    {
        return Action::make('createUser')
            ->label('Crear usuario')
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalDescription('Se genera una contraseña segura que verás una sola vez para entregársela a la persona.')
            ->modalWidth('2xl')
            ->schema([
                // Dos columnas en computador, una en celular (D-50).
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('name')->label('Nombre')->required()->maxLength(120),
                    TextInput::make('email')->label('Correo (usuario para ingresar)')->email()->required()->maxLength(160),
                    TextInput::make('phone')->label('Celular')->tel()->maxLength(20)->helperText('Obligatorio para vendedores y clientes.'),
                ]),
                ...self::roleFields(),
                self::deliveryField(),
            ])
            ->action(function (array $data, Action $action): void {
                self::run($action, function () use ($data): void {
                    $created = app(CreateUserAccount::class)->handle($data['name'], $data['email'], $data['phone'] ?? null, self::chosenRoles($data), self::actor(), isset($data['supplier_id']) ? (int) $data['supplier_id'] : null);
                    self::showPassword($created['user'], $created['password'], $data['send_via'] ?? []);
                });
            });
    }

    private static function editAccessAction(): Action
    {
        return Action::make('editAccess')
            ->label('Roles y acceso')
            ->icon(Heroicon::OutlinedKey)
            ->modalHeading(fn (User $record) => 'Roles y acceso de '.$record->name)
            ->modalDescription('Marca todos los roles que tiene la persona: sus permisos se suman.')
            ->modalWidth('2xl')
            ->fillForm(fn (User $record) => [
                'staff_roles' => array_values(array_filter($record->roleNames(), Permissions::isStaffRole(...))),
                'portal_roles' => $record->portals(),
                'supplier_id' => $record->supplier_id,
                'phone' => $record->phone,
                'is_active' => $record->is_active,
            ])
            ->schema(fn (User $record) => [
                ...self::roleFields($record),
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('phone')->label('Celular')->tel()->maxLength(20)->helperText('Obligatorio si es vendedor.'),
                    Toggle::make('is_active')->label('Activo')->inline(false)->helperText('Desactivar impide ingresar sin borrar su historial.'),
                ]),
            ])
            ->action(fn (User $record, array $data, Action $action) => self::run($action, function () use ($record, $data): void {
                app(UpdateUserAccess::class)->handle($record, self::chosenRoles($data), (bool) $data['is_active'], self::actor(), isset($data['supplier_id']) ? (int) $data['supplier_id'] : null, $data['phone'] ?? null);
                Notification::make()->success()->title('Roles y acceso actualizados')->send();
            }));
    }

    private static function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Nueva contraseña')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->modalHeading(fn (User $record) => 'Nueva contraseña para '.$record->name)
            ->modalDescription('Se genera una contraseña nueva y la actual deja de funcionar.')
            ->schema([self::deliveryField()])
            ->modalSubmitActionLabel('Generar contraseña')
            ->action(fn (User $record, array $data, Action $action) => self::run($action, fn () => self::showPassword($record, app(UpdateUserAccess::class)->resetPassword($record, self::actor()), $data['send_via'] ?? [], isReset: true)));
    }

    /** Por dónde entregar el usuario y la contraseña (WhatsApp con mensaje listo y/o correo). */
    private static function deliveryField(): CheckboxList
    {
        return CheckboxList::make('send_via')->label('Enviar usuario y contraseña por')
            ->options(AccountCredentials::CHANNELS)->default([AccountCredentials::WHATSAPP, AccountCredentials::EMAIL])
            ->columns(2)->helperText('Correo: se envía solo. WhatsApp: te dejamos el mensaje listo al número del celular para que lo envíes.');
    }

    /**
     * Roles en dos grupos con casillas (D-63): quien trabaja en el panel y los portales.
     * Se pueden marcar varios; proveedor y cliente van solos y bloquean los demás.
     *
     * @return list<Component|Field>
     */
    private static function roleFields(?User $record = null): array
    {
        $isExclusive = fn (Get $get): bool => array_intersect((array) ($get('portal_roles') ?? []), Permissions::EXCLUSIVE_ROLES) !== [];

        return [
            CheckboxList::make('staff_roles')->label('Trabaja en el panel')
                ->options(fn () => self::staffRoleOptions())
                ->descriptions(Permissions::DESCRIPTIONS)
                ->columns(['default' => 1, 'sm' => 2])->live()
                ->disabled($isExclusive)
                ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Entra al panel /admin con verificación en dos pasos. Si marcas varios, puede hacer lo de todos.'),
            CheckboxList::make('portal_roles')->label('Portales (entra por la tienda en «Ingresar»)')
                ->options(fn () => self::portalRoleOptions($record))
                ->descriptions(Permissions::DESCRIPTIONS)
                ->columns(['default' => 1, 'sm' => 2])->live()
                ->disableOptionWhen(function (string $value, Get $get): bool {
                    $chosen = array_merge((array) ($get('staff_roles') ?? []), (array) ($get('portal_roles') ?? []));
                    $others = array_diff($chosen, [$value]);

                    if (in_array($value, Permissions::EXCLUSIVE_ROLES, true)) {
                        return $others !== [];
                    }

                    return array_intersect($others, Permissions::EXCLUSIVE_ROLES) !== [];
                })
                ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Ej.: alguien que vende y además lleva los pedidos: marca Vendedor y Mensajero.'),
            Select::make('supplier_id')->label('Proveedor')->native(false)->searchable()
                ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))
                ->visible(fn (Get $get) => in_array('supplier', (array) ($get('portal_roles') ?? []), true))
                ->required(fn (Get $get) => in_array('supplier', (array) ($get('portal_roles') ?? []), true)),
            Callout::make('Podrá entrar a')->info()
                ->description(fn (Get $get) => self::accessSummary(self::chosenRoles(['staff_roles' => $get('staff_roles'), 'portal_roles' => $get('portal_roles')])))
                ->visible(fn (Get $get) => self::chosenRoles(['staff_roles' => $get('staff_roles'), 'portal_roles' => $get('portal_roles')]) !== []),
        ];
    }

    /** @return array<string, string> */
    private static function staffRoleOptions(): array
    {
        $roles = [];

        if (self::actor()->hasRole(Permissions::SUPER_ADMIN)) {
            $roles[Permissions::SUPER_ADMIN] = Permissions::roleLabel(Permissions::SUPER_ADMIN);
        }

        foreach (array_keys(Permissions::ROLES) as $role) {
            $roles[$role] = Permissions::roleLabel($role);
        }

        return $roles;
    }

    /**
     * Cliente solo se ofrece al crear o si ya lo es: la cuenta de cliente nace con su celular.
     *
     * @return array<string, string>
     */
    private static function portalRoleOptions(?User $record): array
    {
        $order = ['seller', 'courier', 'supplier', 'customer'];
        $roles = [];

        foreach ($order as $role) {
            if ($role === 'customer' && $record !== null && $record->customer_id === null) {
                continue;
            }

            $roles[$role] = Permissions::roleLabel($role);
        }

        return $roles;
    }

    /**
     * Une las dos listas de casillas en una sola lista de roles.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function chosenRoles(array $data): array
    {
        $roles = array_merge((array) ($data['staff_roles'] ?? []), (array) ($data['portal_roles'] ?? []));

        return array_values(array_unique(array_filter(array_map('strval', $roles), fn (string $role) => $role !== '')));
    }

    /** @param  list<string>  $roles */
    private static function accessSummary(array $roles): string
    {
        $places = [];

        if (array_filter($roles, Permissions::isStaffRole(...)) !== []) {
            $places[] = 'el panel';
        }

        $portals = ['seller' => 'portal de vendedor', 'courier' => 'portal de mensajero', 'supplier' => 'portal de proveedor', 'customer' => 'su cuenta de cliente'];

        foreach ($portals as $role => $place) {
            if (in_array($role, $roles, true)) {
                $places[] = $place;
            }
        }

        $last = array_pop($places);
        $text = $places === [] ? (string) $last : implode(', ', $places).' y '.$last;

        return ucfirst($text).'. Usa un solo correo y contraseña para todo.';
    }

    /** @return list<string> */
    private static function staffLabels(): array
    {
        return array_map(Permissions::roleLabel(...), [Permissions::SUPER_ADMIN, ...array_keys(Permissions::ROLES)]);
    }

    /** @param  list<string>  $channels */
    private static function showPassword(User $user, string $password, array $channels = [], bool $isReset = false): void
    {
        $delivery = app(AccountCredentials::class)->deliver($user, $password, $channels, $isReset);

        Notification::make()->success()->persistent()
            ->title('Contraseña de '.$user->name)
            ->body("Usuario: {$user->email}\nContraseña: {$password}\n\n"
                .($delivery['emailed'] ? "Se envió por correo a {$user->email}. " : '')
                .'Cópiala ahora: no se vuelve a mostrar. Entra por '.AccountCredentials::loginUrl($user))
            ->actions($delivery['whatsapp'] !== null ? [
                Action::make('whatsapp')->label('Enviar por WhatsApp')->button()->color('success')
                    ->url($delivery['whatsapp'], shouldOpenInNewTab: true),
            ] : [])
            ->send();
    }

    /** @param Closure(): void $callback */
    private static function run(Action $action, Closure $callback): void
    {
        try {
            $callback();
        } catch (AccessRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }
    }

    private static function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
