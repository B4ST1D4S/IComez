<?php

namespace App\Filament\Resources\Orders;

use App\Domain\Orders\Actions\RegisterShipment;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierConfirmations;
use App\Enums\OrderStatus;
use App\Enums\SupplierConfirmationStatus;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\SupplierConfirmation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Botones de trazabilidad del pedido (ADR-018): consulta de existencia al proveedor y
 * guías de envío o devolución.
 */
final class OrderTraceActions
{
    /** Preguntar al proveedor por WhatsApp (un botón por proveedor pendiente). @return list<Action> */
    public static function askSuppliers(Order $order): array
    {
        if ($order->status !== OrderStatus::Pending || ! self::can('orders.manage')) {
            return [];
        }

        return $order->supplierConfirmations()->with('supplier.primaryContact', 'order')->get()
            ->reject(fn (SupplierConfirmation $confirmation) => $confirmation->status === SupplierConfirmationStatus::Confirmed)
            ->map(fn (SupplierConfirmation $confirmation) => Action::make('askSupplier'.$confirmation->id)
                ->label('Preguntar a '.$confirmation->supplier->name)
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color('warning')
                ->url(SupplierConfirmations::whatsappLink($confirmation), shouldOpenInNewTab: true)
                ->visible(SupplierConfirmations::whatsappLink($confirmation) !== null))
            ->values()->all();
    }

    /** Registrar en el panel lo que el proveedor respondió por teléfono o chat. */
    public static function recordSupplierAnswer(): Action
    {
        return Action::make('recordSupplierAnswer')
            ->label('Respuesta del proveedor')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->visible(fn (Order $record) => $record->status === OrderStatus::Pending && self::can('orders.manage')
                && $record->supplierConfirmations()->where('status', '!=', SupplierConfirmationStatus::Confirmed->value)->exists())
            ->modalDescription('Si el proveedor te respondió por chat o llamada, regístralo aquí. Si todo está disponible, el pedido se confirma solo.')
            ->schema(fn (Order $record) => [...$record->supplierConfirmations()->with('supplier')->where('status', '!=', SupplierConfirmationStatus::Confirmed->value)->get()
                ->flatMap(fn (SupplierConfirmation $confirmation) => collect($confirmation->items)->map(fn (array $item) => ToggleButtons::make("answers.{$confirmation->id}.{$item['order_item_id']}")
                    ->label("{$item['quantity']} × {$item['name']} · {$confirmation->supplier->name}")
                    ->options(['yes' => 'Sí hay', 'no' => 'No hay'])->colors(['yes' => 'success', 'no' => 'danger'])
                    ->inline()->required()))
                ->all(), TextInput::make('note')->label('Nota')->maxLength(250)])
            ->action(function (Order $record, array $data, Action $action): void {
                try {
                    foreach ($data['answers'] ?? [] as $confirmationId => $answers) {
                        $confirmation = $record->supplierConfirmations()->findOrFail($confirmationId);
                        app(SupplierConfirmations::class)->respond($confirmation, array_map(fn ($value) => $value === 'yes', $answers), 'panel', self::user(), $data['note'] ?? null);
                    }
                } catch (OrderRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title($record->refresh()->status === OrderStatus::Confirmed ? 'Pedido confirmado' : 'Respuesta registrada')->send();
            });
    }

    /** Nuevo enlace para el proveedor (si venció). */
    public static function renewSupplierLinks(): Action
    {
        return Action::make('renewSupplierLinks')
            ->label('Nuevo enlace al proveedor')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (Order $record) => $record->status === OrderStatus::Pending && self::can('orders.manage')
                && $record->supplierConfirmations()->where('status', SupplierConfirmationStatus::Pending->value)->where('expires_at', '<', now())->exists())
            ->action(function (Order $record): void {
                $record->supplierConfirmations()->where('status', SupplierConfirmationStatus::Pending->value)->get()
                    ->each(fn (SupplierConfirmation $confirmation) => app(SupplierConfirmations::class)->renew($confirmation));
                Notification::make()->success()->title('Enlaces renovados. Vuelve a enviarlos con «Preguntar a…».')->send();
            });
    }

    /** Guía de envío por transportadora o de devolución, con foto o PDF obligatoria. */
    public static function registerShipment(): Action
    {
        return Action::make('registerShipment')
            ->label('Registrar guía')
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('info')
            ->visible(fn (Order $record) => $record->status !== OrderStatus::Cancelled && $record->status !== OrderStatus::Pending && self::can('orders.logistics'))
            ->modalHeading('Guía de la transportadora')
            ->modalDescription('La guía queda guardada para la trazabilidad de la venta. Con la guía de envío, el pedido pasa solo a «Despachado».')
            ->schema([
                ToggleButtons::make('kind')->label('Tipo')->inline()->required()->default('outbound')
                    ->options(['outbound' => 'Envío al cliente', 'return' => 'Devolución']),
                Select::make('carrier')->label('Transportadora')->required()->native(false)
                    ->options(array_combine(array_keys(Shipment::CARRIERS), array_keys(Shipment::CARRIERS)))->live(),
                TextInput::make('carrier_other')->label('¿Cuál?')->maxLength(60)
                    ->visible(fn (Get $get) => $get('carrier') === 'Otra')->required(fn (Get $get) => $get('carrier') === 'Otra'),
                TextInput::make('tracking_number')->label('Número de guía')->required()->maxLength(40),
                FileUpload::make('guide_path')->label('Foto o PDF de la guía')->required()
                    ->disk(Shipment::GUIDE_DISK)->directory('shipping-guides')->visibility('private')
                    ->acceptedFileTypes(['image/*', 'application/pdf'])->maxSize(8192),
                TextInput::make('notes')->label('Nota')->maxLength(250),
            ])
            ->action(function (Order $record, array $data, Action $action): void {
                try {
                    app(RegisterShipment::class)->handle(
                        $record,
                        $data['carrier'] === 'Otra' ? (string) $data['carrier_other'] : (string) $data['carrier'],
                        (string) $data['tracking_number'],
                        (string) $data['guide_path'],
                        self::user(),
                        (string) $data['kind'],
                        $data['notes'] ?? null,
                    );
                } catch (OrderRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title('Guía registrada')->body('Avísale al cliente con «Avisar estado por WhatsApp»: el mensaje ya incluye la guía.')->send();
            });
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
