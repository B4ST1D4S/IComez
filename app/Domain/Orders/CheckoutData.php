<?php

namespace App\Domain\Orders;

use App\Domain\Deliveries\Coordinates;
use App\Enums\PaymentMethod;
use App\Enums\SalesChannel;

/**
 * Datos del pedido: los diligencia el cliente en la tienda o el personal en el panel
 * para pedidos de WhatsApp, redes o venta directa (ya validados por el formulario).
 */
final readonly class CheckoutData
{
    /**
     * @param  string  $phone  Celular normalizado: 57 + 10 dígitos.
     * @param  ?int  $recordedById  Usuario del personal que registra el pedido (canales fuera de la web).
     * @param  ?int  $shippingFeeOverride  Envío acordado con el cliente (solo pedidos del panel).
     * @param  ?int  $sellerId  Vendedor al que se atribuye el pedido (su enlace, su sesión o el panel).
     * @param  ?Coordinates  $location  Punto de entrega que el cliente compartió con su GPS (opcional, D-37).
     * @param  ?int  $bonusId  Bono de descuento de la cuenta del cliente que se usa en este pedido (D-55).
     * @param  ?string  $paymentMethodName  Nombre del medio propio cuando el método es «Custom» (D-56).
     */
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email,
        public int $shippingZoneId,
        public string $address,
        public ?string $neighborhood,
        public ?string $addressDetails,
        public ?string $notes,
        public PaymentMethod $paymentMethod,
        public bool $acceptsDataPolicy,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?int $userId = null,
        public SalesChannel $channel = SalesChannel::Web,
        public ?int $recordedById = null,
        public ?int $shippingFeeOverride = null,
        public ?int $sellerId = null,
        public ?Coordinates $location = null,
        public ?int $bonusId = null,
        public ?string $paymentMethodName = null,
    ) {}

    /** Convierte un celular colombiano escrito de cualquier forma a 57 + 10 dígitos, o null si no es válido. */
    public static function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '57')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^3\d{9}$/', $digits) === 1 ? '57'.$digits : null;
    }
}
