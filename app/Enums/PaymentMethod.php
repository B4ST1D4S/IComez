<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Métodos de pago (sección 16). En la tienda v1 solo se ofrecen transferencia/Nequi
 * y contra entrega (ADR-007); la pasarela llega con D-07.
 */
enum PaymentMethod: string implements HasLabel
{
    case BankTransfer = 'bank_transfer';
    case CashOnDelivery = 'cash_on_delivery';
    case Cash = 'cash';
    case Gateway = 'gateway';
    /** Medio propio creado en Configuración comercial (D-56); su nombre va en orders.payment_method_name. */
    case Custom = 'custom';

    public function getLabel(): string
    {
        return match ($this) {
            self::BankTransfer => 'Transferencia o Nequi',
            self::CashOnDelivery => 'Contra entrega',
            self::Cash => 'Efectivo',
            self::Gateway => 'Pasarela de pago',
            self::Custom => 'Otro medio',
        };
    }

    /** Métodos que el cliente puede escoger en la tienda. */
    public function isOfferedInStore(): bool
    {
        return in_array($this, [self::BankTransfer, self::CashOnDelivery, self::Custom], true);
    }

    public function customerDescription(): string
    {
        return match ($this) {
            self::BankTransfer => 'Te enviamos los datos por WhatsApp después de confirmar la disponibilidad. Pagas solo cuando sabemos que podemos entregarte.',
            self::CashOnDelivery => 'Pagas cuando recibes tu pedido: en efectivo, transferencia o Nequi al mensajero.',
            self::Cash => 'Pago en efectivo.',
            self::Gateway => 'Pago en línea.',
            self::Custom => 'Te contamos los detalles por WhatsApp.',
        };
    }

    /** Texto corto bajo cada opción de pago al pedir en la tienda. */
    public function checkoutHint(): string
    {
        return match ($this) {
            self::BankTransfer => 'Te enviamos los datos apenas confirmemos la disponibilidad.',
            self::CashOnDelivery => 'Pagas al recibir: efectivo, transferencia o Nequi.',
            self::Cash => 'Pago en efectivo.',
            self::Gateway => 'PSE, tarjeta y más. Muy pronto.',
            self::Custom => 'Te contamos los detalles por WhatsApp.',
        };
    }
}
