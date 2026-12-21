<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\OrderTraceActions;
use App\Models\Order;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Pedido '.$this->order()->code;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $order = $this->order();

        return $order->customer_name.' · '.$order->placed_at->timezone('America/Bogota')->format('d/m/Y g:i a');
    }

    /** Pedido, Pagos e Historial en pestañas: menos scroll (la ficha va en la primera). */
    /** Líneas con su proveedor de una vez (la abreviatura VTC_01 va en cada producto). */
    protected function resolveRecord(int|string $key): Order
    {
        /** @var Order $order */
        $order = parent::resolveRecord($key);

        return $order->loadMissing(['items.supplierOffer.supplier', 'items.product.images', 'items.product.defaultVariant.offers.catalogSourceItem']);
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Pedido';
    }

    public function getContentTabIcon(): string|\BackedEnum|null
    {
        return Heroicon::OutlinedShoppingCart;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...OrderTraceActions::askSuppliers($this->order()),
            OrderTraceActions::recordSupplierAnswer(),
            OrderTraceActions::renewSupplierLinks(),
            OrderActions::confirm(),
            OrderActions::assignCourier(),
            OrderActions::authorizeUnpaidDelivery(),
            OrderTraceActions::registerShipment(),
            OrderActions::logistics(),
            OrderActions::registerPayment(),
            OrderActions::complete(),
            ActionGroup::make([
                OrderActions::whatsapp(),
                OrderActions::copyTrackingLink(),
                OrderActions::internalNotes(),
                OrderActions::changePaymentMethod(),
                OrderActions::assignSeller(),
                OrderActions::shippingCost(),
                OrderActions::cancel(),
            ]),
        ];
    }

    private function order(): Order
    {
        $record = $this->getRecord();

        if (! $record instanceof Order) {
            throw new \LogicException('Registro inesperado.');
        }

        return $record;
    }
}
