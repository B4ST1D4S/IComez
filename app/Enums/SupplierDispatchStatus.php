<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Estado de la guía de despacho del proveedor (D-36). Cada cambio queda en el historial de
 * la guía y mueve el pedido cuando la guía cubre todo el pedido.
 */
enum SupplierDispatchStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Incident = 'incident';
    case Returned = 'returned';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Accepted => 'Aceptada',
            self::Dispatched => 'Despachada',
            self::Delivered => 'Entregada',
            self::Incident => 'Novedad',
            self::Returned => 'Devuelta',
            self::Rejected => 'Sin existencia',
            self::Cancelled => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Accepted => 'info',
            self::Dispatched => 'primary',
            self::Delivered => 'success',
            self::Incident => 'danger',
            self::Returned, self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Pending => 'heroicon-o-inbox-arrow-down',
            self::Accepted => 'heroicon-o-hand-thumb-up',
            self::Dispatched => 'heroicon-o-truck',
            self::Delivered => 'heroicon-o-check-badge',
            self::Incident => 'heroicon-o-exclamation-triangle',
            self::Returned => 'heroicon-o-arrow-uturn-left',
            self::Rejected => 'heroicon-o-no-symbol',
            self::Cancelled => 'heroicon-o-x-circle',
        };
    }

    /** Texto del botón con que el proveedor pasa la guía a este estado. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Accepted => 'Aceptar (tengo existencia)',
            self::Rejected => 'No tengo existencia',
            self::Dispatched => 'Despachada',
            self::Delivered => 'Entregada y cobrada',
            self::Incident => 'Reportar novedad',
            self::Returned => 'Devuelta',
            self::Cancelled => 'Cancelar guía',
            self::Pending => 'Volver a pendiente',
        };
    }

    /** Lo que ve el cliente en su seguimiento (sin nombrar al proveedor). */
    public function customerLabel(): string
    {
        return match ($this) {
            self::Pending, self::Accepted => 'Preparando tu envío',
            self::Dispatched => 'En camino: ten tu celular a la mano',
            self::Delivered => 'Entregado',
            self::Incident => 'Tenemos una novedad: te contactaremos por WhatsApp',
            self::Returned => 'Devuelto: te contactaremos por WhatsApp',
            self::Rejected => 'Sin existencia: te contactaremos por WhatsApp',
            self::Cancelled => 'Cancelado',
        };
    }

    /** Estados que exigen una nota (qué pasó). */
    public function requiresNote(): bool
    {
        return in_array($this, [self::Incident, self::Returned, self::Rejected, self::Cancelled], true);
    }

    /**
     * Novedad también antes de salir (D-39): el domiciliario llama al cliente para confirmar
     * dirección, quién recibe o un punto seguro; si no contesta, queda en «Novedad».
     * Desde una novedad sin despachar se puede aceptar, despachar, negar existencia o cancelar;
     * con el paquete ya en la calle, entregar o devolver (lo filtra `SupplierDispatch::nextStates`).
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Accepted, self::Dispatched, self::Incident, self::Rejected, self::Cancelled],
            self::Accepted => [self::Dispatched, self::Incident, self::Rejected, self::Cancelled],
            self::Dispatched => [self::Delivered, self::Incident],
            self::Incident => [self::Accepted, self::Dispatched, self::Delivered, self::Returned, self::Rejected, self::Cancelled],
            self::Rejected => [self::Accepted, self::Cancelled],
            self::Delivered => [self::Returned],
            self::Returned, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }

    /** Sigue abierta (el proveedor todavía tiene algo por hacer). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Accepted, self::Dispatched, self::Incident], true);
    }
}
