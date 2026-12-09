<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Estado financiero del pedido (sección 15.1). No se cambia a mano: se deriva de los
 * pagos aprobados (App\Domain\Orders\Actions\ReviewPayment). Nunca se marca como pagado
 * porque el cliente volvió a la página de confirmación (sección 16).
 */
enum PaymentStatus: string implements HasColor, HasLabel
{
    case Unpaid = 'unpaid';
    case DepositReceived = 'deposit_received';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unpaid => 'Sin pago',
            self::DepositReceived => 'Anticipo recibido',
            self::PartiallyPaid => 'Pago parcial',
            self::Paid => 'Pagado',
            self::PartiallyRefunded => 'Reembolsado parcial',
            self::Refunded => 'Reembolsado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Unpaid => 'gray',
            self::DepositReceived, self::PartiallyPaid => 'warning',
            self::Paid => 'success',
            self::PartiallyRefunded, self::Refunded => 'danger',
        };
    }

    /** Estado según el valor aprobado frente al total del pedido. */
    public static function fromAmounts(int $approvedAmount, int $orderTotal): self
    {
        return match (true) {
            $approvedAmount <= 0 => self::Unpaid,
            $approvedAmount >= $orderTotal => self::Paid,
            default => self::PartiallyPaid,
        };
    }
}
