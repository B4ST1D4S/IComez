<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Estado comercial del pedido (sección 15.1). Independiente del financiero y del logístico.
 * Flujo v1 (ADR-007): Pendiente → Confirmado (disponibilidad confirmada con el proveedor)
 * → En proceso → Completado. Se puede cancelar mientras no esté completado.
 */
enum OrderStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Pending => 'Pendiente',
            self::Confirmed => 'Confirmado',
            self::InProgress => 'En proceso',
            self::Completed => 'Completado',
            self::Cancelled => 'Cancelado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Pending => 'warning',
            self::Confirmed => 'info',
            self::InProgress => 'primary',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Pending, self::Cancelled],
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return $target !== $this && in_array($target, $this->transitions(), true);
    }

    /** El pedido sigue vivo (no cerrado). */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Completed, self::Cancelled], true);
    }

    /** Texto para el cliente en la página de seguimiento. */
    public function customerMessage(?PaymentMethod $method = null): string
    {
        if ($this === self::Confirmed && $method === PaymentMethod::CashOnDelivery) {
            return 'Confirmamos la disponibilidad de tu pedido. Lo pagas al recibirlo: ten el valor a la mano.';
        }

        return match ($this) {
            self::Draft, self::Pending => 'Recibimos tu pedido. Estamos confirmando la disponibilidad con nuestros aliados; te escribiremos por WhatsApp antes de cobrarte.',
            self::Confirmed => 'Confirmamos la disponibilidad de tu pedido. Te enviamos las instrucciones de pago por WhatsApp.',
            self::InProgress => 'Tu pedido está en preparación y pronto saldrá hacia tu dirección.',
            self::Completed => '¡Pedido entregado! Gracias por comprar en IComez.',
            self::Cancelled => 'Este pedido fue cancelado. Si tienes dudas, escríbenos por WhatsApp.',
        };
    }
}
