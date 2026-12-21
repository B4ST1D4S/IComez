<?php

namespace App\Filament\Resources\Orders;

use App\Domain\Deliveries\Actions\AssignCourier;
use App\Domain\Deliveries\Actions\AuthorizeUnpaidDelivery;
use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\ChangePaymentMethod;
use App\Domain\Orders\Actions\RegisterPayment;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sellers\SellerCommissions;
use App\Enums\DeliveryStatus;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Support\Fields;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\PaymentOptions;
use App\Support\WhatsApp;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Botones de la página del pedido. Toda la validación vive en App\Domain\Orders;
 * aquí solo se arma el formulario y se muestran los mensajes.
 */
final class OrderActions
{
    public static function confirm(): Action
    {
        return Action::make('confirm')
            ->label('Confirmar disponibilidad')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Order $record) => $record->status->canTransitionTo(OrderStatus::Confirmed) && self::can('orders.manage'))
            ->requiresConfirmation()
            ->modalDescription('Confirma solo cuando el proveedor (o tu stock) asegure las unidades. Después solicita el pago al cliente.')
            ->action(fn (Order $record, Action $action) => self::run($action, 'Pedido confirmado', fn () => app(ChangeOrderStatus::class)->handle($record, OrderStatus::Confirmed, self::user())));
    }

    public static function complete(): Action
    {
        return Action::make('complete')
            ->label('Completar')
            ->icon(Heroicon::OutlinedFlag)
            ->color('success')
            ->visible(fn (Order $record) => $record->status->canTransitionTo(OrderStatus::Completed) && self::can('orders.manage'))
            ->requiresConfirmation()
            ->modalDescription('Requiere que el pedido esté entregado y pagado por completo. Descuenta el stock propio reservado.')
            ->action(fn (Order $record, Action $action) => self::run($action, 'Pedido completado', fn () => app(ChangeOrderStatus::class)->handle($record, OrderStatus::Completed, self::user())));
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Cancelar pedido')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Order $record) => $record->status->canTransitionTo(OrderStatus::Cancelled) && self::can('orders.cancel'))
            ->modalDescription('Libera el stock propio reservado. No se puede deshacer.')
            ->schema([
                Textarea::make('reason')->label('Motivo')->required()->rows(2)->maxLength(255),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action, 'Pedido cancelado', fn () => app(ChangeOrderStatus::class)->handle($record, OrderStatus::Cancelled, self::user(), $data['reason'])));
    }

    public static function logistics(): Action
    {
        return Action::make('logistics')
            ->label('Logística')
            ->icon(Heroicon::OutlinedTruck)
            ->color('info')
            ->visible(fn (Order $record) => $record->logistics_status->transitions() !== []
                && in_array($record->status, [OrderStatus::Confirmed, OrderStatus::InProgress, OrderStatus::Completed], true)
                && self::can('orders.logistics'))
            ->modalHeading('Cambiar estado logístico')
            ->modalWidth('md')
            // Primero el paso siguiente (ya elegido); volver atrás queda al final y marcado.
            ->fillForm(fn (Order $record) => ['status' => collect(self::logisticsOptions($record))->reject(fn (string $label) => str_starts_with($label, '↩'))->keys()->first()])
            ->schema(fn (Order $record) => [
                Select::make('status')->label('Nuevo estado')->required()->native(false)
                    ->options(self::logisticsOptions($record))
                    ->helperText(self::canDispatch($record) || ! in_array(LogisticsStatus::Dispatched, $record->logistics_status->transitions(), true)
                        ? null
                        : 'Para despachar, primero usa «Registrar guía» (transportadora) o «Asignar mensajero».'),
                TextInput::make('note')->label('Nota')->maxLength(255)->helperText('Obligatoria si es una incidencia (ej. cliente ausente).'),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action, 'Estado logístico actualizado', fn () => app(ChangeLogisticsStatus::class)->handle(
                $record,
                LogisticsStatus::from((string) $data['status']),
                self::user(),
                $data['note'] ?? null,
            )));
    }

    /** Entrega local con mensajero (ADR-014). Los envíos por transportadora van con guía. */
    public static function assignCourier(): Action
    {
        return Action::make('assignCourier')
            ->label(fn (Order $record) => $record->delivery === null ? 'Asignar mensajero' : 'Cambiar mensajero')
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('info')
            ->visible(fn (Order $record) => in_array($record->status, [OrderStatus::Confirmed, OrderStatus::InProgress], true)
                && ! in_array($record->logistics_status, [LogisticsStatus::Delivered, LogisticsStatus::Returned], true)
                && $record->delivery?->status !== DeliveryStatus::Delivered
                && self::can('orders.logistics'))
            ->modalHeading('Mensajero para la entrega local')
            ->modalDescription('El mensajero ve este pedido en su portal (dirección, contacto y productos; nunca precios de compra). Al salir, el cliente ve el avance del recorrido.')
            ->modalWidth('md')
            ->fillForm(fn (Order $record) => ['courier_id' => $record->delivery?->courier_id])
            ->schema([
                Select::make('courier_id')->label('Mensajero')->required()->native(false)->searchable()
                    ->options(fn () => User::query()->role('courier')->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->helperText('Créalo en Usuarios con el rol «Portal · Mensajero» (empleado o independiente).'),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action, 'Mensajero asignado', function () use ($record, $data): Order {
                app(AssignCourier::class)->handle($record, User::query()->findOrFail((int) $data['courier_id']), self::user());

                return $record->refresh();
            }));
    }

    /**
     * Autoriza al mensajero a entregar con saldo pendiente (crédito, cliente conocido…). Sin
     * esto, el mensajero no puede entregar sin registrar el cobro. Queda en el historial.
     */
    public static function authorizeUnpaidDelivery(): Action
    {
        return Action::make('authorizeUnpaidDelivery')
            ->label('Autorizar entrega sin pago')
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('danger')
            ->visible(fn (Order $record) => $record->delivery !== null
                && $record->delivery->status !== DeliveryStatus::Delivered
                && $record->delivery->unpaid_authorized_at === null
                && $record->payment_method !== PaymentMethod::CashOnDelivery
                && $record->balanceToCollect() > 0
                && self::can('payments.approve'))
            ->modalHeading('Entregar sin pago')
            ->modalDescription(fn (Order $record) => 'El mensajero podrá entregar sin cobrar el saldo de '.Fields::cop($record->balanceToCollect()).'. Queda registrado a tu nombre en el historial del pedido.')
            ->modalWidth('md')
            ->schema([
                Textarea::make('note')->label('Motivo')->required()->minLength(5)->maxLength(250)->rows(2)
                    ->placeholder('Ej. crédito a 8 días acordado con el cliente'),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action, 'Entrega sin pago autorizada', function () use ($record, $data): Order {
                app(AuthorizeUnpaidDelivery::class)->handle($record->delivery, self::user(), (string) $data['note']);

                return $record->refresh();
            }));
    }

    public static function registerPayment(): Action
    {
        return Action::make('registerPayment')
            ->label('Registrar pago')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('warning')
            // Solo si queda saldo sin pagos por aprobar: así no se registra dos veces lo mismo.
            ->visible(fn (Order $record) => $record->status !== OrderStatus::Cancelled && $record->balanceToCollect() > 0 && self::can('payments.register'))
            ->modalDescription('El pago queda «Por verificar» hasta que un rol autorizado lo apruebe. El contra entrega lo registra el mensajero al entregar.')
            ->modalWidth('lg')
            ->fillForm(fn (Order $record) => [
                'amount' => $record->balanceToCollect(),
                'method' => $record->payment_method === PaymentMethod::CashOnDelivery && $record->logistics_status !== LogisticsStatus::Delivered ? PaymentMethod::Cash->value : $record->payment_method->value,
                'paid_at' => now(),
            ])
            ->schema([
                Select::make('method')->label('Método')->required()->native(false)
                    ->options(fn (Order $record) => collect(PaymentMethod::cases())
                        ->reject(fn (PaymentMethod $method) => $method === PaymentMethod::Gateway
                            || ($method === PaymentMethod::CashOnDelivery && $record->logistics_status !== LogisticsStatus::Delivered))
                        ->mapWithKeys(fn (PaymentMethod $method) => [$method->value => $method->getLabel()])),
                Fields::money('amount', 'Valor recibido')->required()->minValue(1),
                TextInput::make('reference')->label('Referencia o número de transacción')->maxLength(255),
                DateTimePicker::make('paid_at')->label('Fecha del pago')->required()->seconds(false)->timezone('America/Bogota'),
                FileUpload::make('evidence_path')->label('Comprobante')
                    ->disk(Payment::EVIDENCE_DISK)->directory('payment-evidence')->visibility('private')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])->maxSize(5120)
                    ->helperText('Imagen o PDF, máximo 5 MB. Se guarda en almacenamiento privado.'),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action, 'Pago registrado: pendiente de verificación', fn () => app(RegisterPayment::class)->handle(
                $record,
                PaymentMethod::from((string) $data['method']),
                (int) $data['amount'],
                self::user(),
                $data['reference'] ?? null,
                $data['evidence_path'] ?? null,
                isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : null,
            )));
    }

    /** Cambia cómo pagará el cliente (por ejemplo, a contra entrega: el mensajero cobra al entregar). */
    public static function changePaymentMethod(): Action
    {
        return Action::make('changePaymentMethod')
            ->label('Cambiar método de pago')
            ->icon(Heroicon::OutlinedCreditCard)
            ->visible(fn (Order $record) => self::can('orders.manage') && $record->balanceDue() > 0
                && ! in_array($record->status, [OrderStatus::Cancelled, OrderStatus::Completed], true))
            ->modalDescription('Si eliges «Contra entrega», el mensajero verá que debe cobrar al entregar y registrará cómo le pagaron.')
            ->fillForm(fn (Order $record) => ['method' => app(PaymentOptions::class)->valueFor($record->payment_method, $record->payment_method_name)])
            ->schema([
                Select::make('method')->label('¿Cómo pagará el cliente?')->required()->native(false)
                    ->options(fn () => app(PaymentOptions::class)->panelOptions()),
                TextInput::make('note')->label('Motivo (opcional)')->maxLength(200),
            ])
            ->action(function (Order $record, array $data, Action $action): void {
                $payment = app(PaymentOptions::class)->resolveForPanel((string) $data['method']);

                self::run($action, 'Método de pago actualizado', fn () => app(ChangePaymentMethod::class)->handle(
                    $record, $payment['method'], self::user(), $data['note'] ?? null, $payment['name'],
                ));
            });
    }

    public static function whatsapp(): Action
    {
        return Action::make('whatsapp')
            ->label('Avisar estado por WhatsApp')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->url(fn (Order $record) => WhatsApp::statusUpdateLink($record), shouldOpenInNewTab: true);
    }

    public static function copyTrackingLink(): Action
    {
        return Action::make('trackingLink')
            ->label('Enlace de seguimiento')
            ->icon(Heroicon::OutlinedLink)
            ->modalHeading('Enlace de seguimiento del cliente')
            ->modalDescription('Compártelo solo con el cliente: quien lo tenga puede ver el pedido.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->schema(fn (Order $record) => [
                TextInput::make('url')->label('Enlace')->default($record->trackingUrl())->readOnly()->copyable(),
            ]);
    }

    public static function internalNotes(): Action
    {
        return Action::make('internalNotes')
            ->label('Nota interna')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn () => self::can('orders.manage'))
            ->fillForm(fn (Order $record) => ['internal_notes' => $record->internal_notes])
            ->schema([
                Textarea::make('internal_notes')->label('Notas internas (el cliente no las ve)')->rows(4)->maxLength(2000),
            ])
            ->action(function (Order $record, array $data): void {
                $record->update(['internal_notes' => $data['internal_notes'] ?? null]);
                Notification::make()->success()->title('Nota guardada')->send();
            });
    }

    /** Asigna o quita el vendedor del pedido (ADR-017); su comisión se ajusta sola. */
    public static function assignSeller(): Action
    {
        return Action::make('assignSeller')
            ->label('Vendedor')
            ->icon(Heroicon::OutlinedUserCircle)
            ->visible(fn (Order $record) => self::can('orders.manage') && $record->status !== OrderStatus::Cancelled)
            ->fillForm(fn (Order $record) => ['seller_id' => $record->seller_id])
            ->schema([
                Select::make('seller_id')->label('Vendedor del pedido')->searchable()
                    ->options(fn () => User::role('seller')->where('organization_id', app(CurrentOrganization::class)->id())->orderBy('name')->pluck('name', 'id'))
                    ->helperText('Vacío = sin vendedor. No se puede cambiar si la comisión ya se causó o se pagó.'),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action, 'Vendedor actualizado', fn () => app(SellerCommissions::class)->assignSeller(
                $record,
                filled($data['seller_id'] ?? null) ? User::query()->find($data['seller_id']) : null,
                self::user(),
            )));
    }

    /**
     * Costo real de mensajería que pagó la tienda (D-33). Se usa para liquidar comisiones
     * sobre la ganancia: si la comisión está «Por pagar», se reliquida sola.
     */
    public static function shippingCost(): Action
    {
        return Action::make('shippingCost')
            ->label('Costo de mensajería')
            ->icon(Heroicon::OutlinedTruck)
            ->visible(fn (Order $record) => self::can('orders.manage') && self::can('offers.view_costs') && $record->status !== OrderStatus::Cancelled)
            ->fillForm(fn (Order $record) => ['shipping_cost' => $record->shipping_cost])
            ->schema([
                Fields::money('shipping_cost', 'Lo que pagó la tienda por la mensajería o la guía')
                    ->helperText(fn (Order $record) => 'El cliente pagó '.Fields::cop($record->shipping_fee).' de envío. Vacío = se toma lo que pagó el cliente, o la tarifa de la zona si el envío fue gratis.'),
            ])
            ->action(fn (Order $record, array $data, Action $action) => self::run($action, 'Costo de mensajería guardado', fn () => app(SellerCommissions::class)->registerShippingCost(
                $record,
                filled($data['shipping_cost'] ?? null) ? (int) $data['shipping_cost'] : null,
                self::user(),
            )));
    }

    /**
     * Estados a los que puede pasar el pedido: hacia adelante primero; «Despachado» solo si
     * ya tiene guía o mensajero (ADR-018); los pasos hacia atrás, al final y marcados.
     *
     * @return array<string, string>
     */
    private static function logisticsOptions(Order $record): array
    {
        $backwards = [LogisticsStatus::Preparing->value => [LogisticsStatus::PendingDispatch]];
        $back = $backwards[$record->logistics_status->value] ?? [];

        return collect($record->logistics_status->transitions())
            ->reject(fn (LogisticsStatus $status) => $status === LogisticsStatus::Dispatched && ! self::canDispatch($record))
            ->sortBy(fn (LogisticsStatus $status) => in_array($status, $back, true) ? 1 : 0)
            ->mapWithKeys(fn (LogisticsStatus $status) => [$status->value => in_array($status, $back, true) ? '↩ Volver a «'.$status->getLabel().'»' : $status->getLabel()])
            ->all();
    }

    private static function canDispatch(Order $record): bool
    {
        return $record->shipments()->where('kind', 'outbound')->exists() || $record->delivery()->exists();
    }

    /** Ejecuta una acción de dominio y traduce sus errores a notificaciones. */
    private static function run(Action $action, string $success, Closure $callback): void
    {
        try {
            $result = $callback();
        } catch (OrderRuleException $exception) {
            Notification::make()->danger()
                ->title($exception->reasons === [] ? $exception->getMessage() : 'No se pudo:')
                ->body($exception->reasons === [] ? null : '• '.implode("\n• ", $exception->reasons))
                ->persistent()
                ->send();
            $action->halt();

            return;
        }

        $notification = Notification::make()->success()->title($success);

        // Tras cambiar el estado, el aviso al cliente queda listo para enviar con un toque.
        if ($result instanceof Order && ($link = WhatsApp::statusUpdateLink($result)) !== null) {
            $notification->body('Avísale al cliente para que sepa en qué va su pedido.')->persistent()->actions([
                Action::make('notifyCustomer')->label('Avisar al cliente por WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->button()->color('success')->url($link, shouldOpenInNewTab: true)->close(),
            ]);
        }

        $notification->send();
    }

    private static function can(string $permission): bool
    {
        return auth()->user()?->can($permission) ?? false;
    }

    private static function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
