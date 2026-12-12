<?php

namespace App\Support;

use App\Domain\Sales\CartLine;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\ShippingZone;

/**
 * Enlaces "click to chat" de WhatsApp (wa.me). No usa la API oficial (D-11).
 */
final class WhatsApp
{
    public static function link(?string $number, string $message = ''): ?string
    {
        if (blank($number)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $number);

        return 'https://wa.me/'.$digits.($message !== '' ? '?text='.rawurlencode($message) : '');
    }

    /** Enlace para compartir un mensaje con cualquier contacto (la persona elige a quién). */
    public static function share(string $message): string
    {
        return 'https://wa.me/?text='.rawurlencode($message);
    }

    /**
     * Lista armada en la tienda para terminar la compra por chat (ADR-013). Incluye los
     * códigos de producto para registrar el pedido en el panel sin buscar y el enlace de
     * cada producto: WhatsApp muestra la foto del primero como vista previa (no permite
     * adjuntar imágenes desde un enlace wa.me).
     *
     * @param  list<CartLine>  $lines
     */
    public static function cartMessage(array $lines, ?ShippingZone $zone = null, ?string $openOrderCode = null): string
    {
        $message = [$openOrderCode !== null
            ? "Hola IComez, quiero sumar esto a mi pedido *{$openOrderCode}*:"
            : 'Hola IComez, quiero hacer este pedido:'];
        $subtotal = 0;

        foreach ($lines as $line) {
            $subtotal += $line->total();
            $message[] = "• {$line->quantity} × {$line->variant->displayName()} ({$line->variant->product->code}) — ".Money::format($line->total());
            $message[] = '  '.$line->variant->product->storeUrl();
        }

        if ($openOrderCode === null && $zone !== null) {
            $fee = $zone->feeFor($subtotal);
            $message[] = 'Entrega en '.$zone->name.': '.($fee === 0 ? 'gratis' : Money::format($fee));
            $subtotal += $fee;
        }

        $message[] = '*Total: '.Money::format($subtotal).'*';

        return implode("\n", $message);
    }

    /**
     * Aviso al cliente con el estado actual de su pedido: lo envía el equipo desde el
     * panel después de cada cambio (wa.me, sin API). Solo datos públicos del pedido.
     */
    public static function statusUpdateMessage(Order $order): string
    {
        $name = trim(explode(' ', trim($order->customer_name))[0]);
        $hello = 'Hola'.($name !== '' ? ' '.$name : '').', te escribimos de IComez.';
        $code = "*{$order->code}*";
        $due = $order->balanceDue();
        $estimate = $order->shippingZone?->delivery_estimate;

        $body = match (true) {
            $order->status === OrderStatus::Cancelled => "Tu pedido {$code} fue cancelado. Si tienes dudas o quieres pedirlo de nuevo, respóndenos por aquí.",
            $order->logistics_status === LogisticsStatus::Incident => "Tuvimos una novedad con la entrega de tu pedido {$code}. ¿Nos confirmas cuándo y dónde podemos entregarlo?",
            $order->logistics_status === LogisticsStatus::Returned => "Tu pedido {$code} regresó a nuestra bodega. Escríbenos para coordinar una nueva entrega.",
            $order->status === OrderStatus::Completed || $order->logistics_status === LogisticsStatus::Delivered => "¡Tu pedido {$code} fue entregado! Gracias por comprar en IComez. Cualquier cosa, estamos por aquí.",
            in_array($order->logistics_status, [LogisticsStatus::Dispatched, LogisticsStatus::InTransit, LogisticsStatus::OutForDelivery], true) => "Tu pedido {$code} va en camino a {$order->shipping_zone_name}"
                .($estimate ? " (llega en {$estimate})" : '').'. Ten tu celular a la mano.'
                .self::guideLine($order)
                .($due > 0 && $order->payment_method === PaymentMethod::CashOnDelivery ? ' Recuerda tener '.Money::format($due).' para pagar al recibir.' : ''),
            $order->logistics_status === LogisticsStatus::Preparing || $order->status === OrderStatus::InProgress => "Estamos preparando tu pedido {$code}. Te avisamos cuando salga hacia tu dirección.",
            $order->status === OrderStatus::Confirmed => "¡Confirmamos la disponibilidad de tu pedido {$code}!".match (true) {
                $order->payment_status === PaymentStatus::Paid => ' Tu pago ya está registrado; lo alistamos para enviarlo.',
                $order->payment_method === PaymentMethod::CashOnDelivery => ' Pagas '.Money::format($due).' al recibirlo.',
                default => ' Total a pagar: *'.Money::format($due).'*.'.(($details = self::paymentDetails($order)) !== null
                    ? "\n\nPuedes pagar a:\n{$details}\n\nCuando pagues, sube el comprobante en el enlace de abajo (o envíalo por aquí)."
                    : ' Te enviamos por aquí los datos para la transferencia o Nequi; cuando pagues, mándanos el comprobante.'),
            },
            default => "Recibimos tu pedido {$code}. Estamos confirmando la disponibilidad y te escribimos antes de cobrarte.",
        };

        return implode("\n", [$hello, '', $body, '', 'Sigue tu pedido aquí: '.$order->trackingUrl()]);
    }

    /** Datos de pago de la tienda (Configuración comercial), o null si no hay. */
    public static function paymentDetails(Order $order): ?string
    {
        $organization = $order->organization;
        $lines = [];

        if (filled($organization->bank_account_number)) {
            $lines[] = '🏦 '.trim(($organization->bank_name ?? 'Banco').' · '.($organization->bank_account_type ?? 'Cuenta').' '.$organization->bank_account_number);

            if (filled($organization->bank_account_holder)) {
                $lines[] = '   A nombre de '.$organization->bank_account_holder.(filled($organization->bank_account_document) ? ' ('.$organization->bank_account_document.')' : '');
            }
        }

        if (filled($organization->nequi_number)) {
            $lines[] = '📱 Nequi '.$organization->nequi_number;
        }

        if (filled($organization->bre_b_key)) {
            $lines[] = '🔑 Llave Bre-B '.$organization->bre_b_key;
        }

        return $lines === [] ? null : implode("\n", $lines);
    }

    /** Guía de la transportadora para el mensaje (ADR-018). */
    private static function guideLine(Order $order): string
    {
        $shipment = $order->shipments()->where('kind', 'outbound')->first();

        if ($shipment === null) {
            return '';
        }

        return "\n\nGuía {$shipment->carrier}: *{$shipment->tracking_number}*".(($url = $shipment->trackingUrl()) !== null ? "\nRastréala aquí: {$url}" : '');
    }

    /** Enlace para escribirle al cliente con el aviso del estado actual. */
    public static function statusUpdateLink(Order $order): ?string
    {
        return self::link($order->customer_phone, self::statusUpdateMessage($order));
    }

    /** Mensaje con el resumen del pedido para continuar la conversación con IComez. */
    public static function orderMessage(Order $order): string
    {
        $lines = ["Hola IComez, acabo de hacer el pedido *{$order->code}*:"];

        foreach ($order->items as $item) {
            $lines[] = "• {$item->quantity} × {$item->displayName()} — ".Money::format($item->line_total);
        }

        $lines[] = 'Envío a '.$order->shipping_zone_name.': '.($order->shipping_fee === 0 ? 'gratis' : Money::format($order->shipping_fee));
        $lines[] = '*Total: '.Money::format($order->total).'*';
        $lines[] = 'Pago: '.$order->payment_method->getLabel();
        $lines[] = '';
        $lines[] = 'Seguimiento: '.$order->trackingUrl();

        return implode("\n", $lines);
    }
}
