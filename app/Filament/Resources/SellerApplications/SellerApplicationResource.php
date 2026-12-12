<?php

namespace App\Filament\Resources\SellerApplications;

use App\Domain\Access\AccessRuleException;
use App\Domain\Access\Actions\ReviewSellerApplication;
use App\Domain\Sellers\SellerCredentials;
use App\Enums\SellerApplicationStatus;
use App\Filament\Resources\SellerApplications\Pages\ListSellerApplications;
use App\Models\SellerApplication;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Solicitudes de «Quiero vender con IComez». Aprobar crea el usuario vendedor.
 */
class SellerApplicationResource extends Resource
{
    protected static ?string $model = SellerApplication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'solicitud de vendedor';

    protected static ?string $pluralModelLabel = 'solicitudes de vendedores';

    protected static ?string $slug = 'solicitudes-vendedores';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $pending = SellerApplication::query()->where('status', SellerApplicationStatus::Pending->value)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->weight('medium')->description(fn (SellerApplication $record) => $record->email),
                TextColumn::make('phone')->label('Celular')->url(fn (SellerApplication $record) => 'https://wa.me/'.$record->phone, shouldOpenInNewTab: true),
                TextColumn::make('city')->label('Ciudad')->placeholder('—'),
                TextColumn::make('sales_channels')->label('Dónde vende')->wrap()->placeholder('—')
                    ->description(fn (SellerApplication $record) => $record->message),
                TextColumn::make('status')->label('Estado')->badge()->description(fn (SellerApplication $record) => $record->review_note),
                TextColumn::make('created_at')->label('Recibida')->since(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(SellerApplicationStatus::class)->default(SellerApplicationStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')->label('Aprobar')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (SellerApplication $record) => $record->status === SellerApplicationStatus::Pending)
                    ->modalHeading(fn (SellerApplication $record) => "Aprobar a {$record->name}")
                    ->modalDescription('Se crea su usuario de vendedor con una contraseña que verás una sola vez. Al ingresar, deberá completar sus datos.')
                    ->modalSubmitActionLabel('Aprobar')
                    ->modalWidth('md')
                    ->schema([
                        CheckboxList::make('send_via')->label('Enviarle el usuario y la contraseña por')
                            ->options(SellerCredentials::CHANNELS)
                            ->default([SellerCredentials::WHATSAPP, SellerCredentials::EMAIL])
                            ->descriptions(fn (SellerApplication $record) => [
                                SellerCredentials::WHATSAPP => "Se abre WhatsApp con el mensaje listo para {$record->phone}.",
                                SellerCredentials::EMAIL => "Le llega un correo a {$record->email}.",
                            ])
                            ->helperText('Si no eliges ninguno, solo verás los datos aquí para entregarlos tú.'),
                    ])
                    ->action(function (SellerApplication $record, array $data, Action $action): void {
                        try {
                            $password = (string) app(ReviewSellerApplication::class)->handle($record, true, self::actor());
                        } catch (AccessRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                            $action->halt();

                            return;
                        }

                        /** @var list<string> $channels */
                        $channels = array_values($data['send_via'] ?? []);
                        $seller = User::query()->find($record->refresh()->user_id);
                        $whatsapp = $seller !== null ? app(SellerCredentials::class)->deliver($seller, $password, $channels) : null;
                        $sentByEmail = $seller !== null && in_array(SellerCredentials::EMAIL, $channels, true);

                        Notification::make()->success()->persistent()->title('Vendedor aprobado')
                            ->body("Usuario: {$record->email}\nContraseña: {$password}\n\n"
                                .($sentByEmail ? "Le enviamos el correo con sus datos.\n" : '')
                                .'Cópiala ahora: no se vuelve a mostrar. Ingresa en '.route('store.login'))
                            ->actions($whatsapp !== null ? [
                                Action::make('whatsapp')->label('Enviar por WhatsApp')->button()->color('success')
                                    ->url($whatsapp, shouldOpenInNewTab: true),
                            ] : [])
                            ->send();
                    }),
                Action::make('reject')->label('Rechazar')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (SellerApplication $record) => $record->status === SellerApplicationStatus::Pending)
                    ->schema([Textarea::make('note')->label('Motivo')->required()->rows(2)->maxLength(255)])
                    ->action(function (SellerApplication $record, array $data, Action $action): void {
                        try {
                            app(ReviewSellerApplication::class)->handle($record, false, self::actor(), $data['note']);
                            Notification::make()->success()->title('Solicitud rechazada')->send();
                        } catch (AccessRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                            $action->halt();
                        }
                    }),
            ]);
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
            'index' => ListSellerApplications::route('/'),
        ];
    }
}
