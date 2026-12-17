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
                TextColumn::make('role')->label('Rol')->badge()
                    ->state(fn (User $record) => Permissions::roleLabel((string) $record->primaryRole()))
                    ->color(fn (User $record) => $record->isStaff() ? 'primary' : 'gray')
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
                    ...self::roleFields(),
                ]),
                self::deliveryField(),
            ])
            ->action(function (array $data, Action $action): void {
                self::run($action, function () use ($data): void {
                    $created = app(CreateUserAccount::class)->handle($data['name'], $data['email'], $data['phone'] ?? null, $data['role'], self::actor(), isset($data['supplier_id']) ? (int) $data['supplier_id'] : null);
                    self::showPassword($created['user'], $created['password'], $data['send_via'] ?? []);
                });
            });
    }

    private static function editAccessAction(): Action
    {
        return Action::make('editAccess')
            ->label('Acceso')
            ->icon(Heroicon::OutlinedKey)
            ->fillForm(fn (User $record) => ['role' => $record->primaryRole(), 'supplier_id' => $record->supplier_id, 'is_active' => $record->is_active])
            ->schema([
                ...self::roleFields(),
                Toggle::make('is_active')->label('Activo')->helperText('Desactivar impide ingresar sin borrar su historial.'),
            ])
            ->action(fn (User $record, array $data, Action $action) => self::run($action, function () use ($record, $data): void {
                app(UpdateUserAccess::class)->handle($record, $data['role'], (bool) $data['is_active'], self::actor(), isset($data['supplier_id']) ? (int) $data['supplier_id'] : null);
                Notification::make()->success()->title('Acceso actualizado')->send();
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

    /** @return list<Field> */
    private static function roleFields(): array
    {
        return [
            Select::make('role')->label('Rol')->required()->native(false)->live()
                ->options(fn () => CreateUserAccount::assignableRoles(self::actor()))
                ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: '«Personal» entra al panel con verificación en dos pasos. «Portal» entra por la tienda en «Ingresar».'),
            Select::make('supplier_id')->label('Proveedor')->native(false)->searchable()
                ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id'))
                ->visible(fn (Get $get) => $get('role') === 'supplier')
                ->required(fn (Get $get) => $get('role') === 'supplier'),
        ];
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
