<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Organization;

/**
 * Medios de pago que el administrador decide mostrar en la tienda (Configuración comercial):
 *
 * - Transferencia o Nequi y Contra entrega: «Activa» u «Oculta».
 * - Pago en línea y Paga a cuotas (Addi, Sistecrédito…): «Pronto» (anuncio, no se puede elegir)
 *   u «Oculta». Pasarán a «Activa» cuando estén integrados.
 *
 * Siempre queda al menos un medio activo. El servidor valida contra esta lista: un medio oculto
 * no se puede usar aunque se intente forzar.
 */
final class PaymentOptions
{
    public const ACTIVE = 'active';

    public const SOON = 'soon';

    public const HIDDEN = 'hidden';

    /** Medios que se pueden activar hoy (los demás solo se anuncian). */
    public const SELECTABLE = [PaymentMethod::BankTransfer->value, PaymentMethod::CashOnDelivery->value];

    /** Medios por integrar: solo «Pronto» u «Oculta». */
    public const ANNOUNCED = ['gateway', 'installments'];

    public const DEFAULTS = [
        'bank_transfer' => self::ACTIVE,
        'cash_on_delivery' => self::ACTIVE,
        'gateway' => self::SOON,
        'installments' => self::SOON,
        'installments_providers' => 'Addi, Sistecrédito',
    ];

    public function __construct(private Storefront $storefront) {}

    /** @return array{bank_transfer: string, cash_on_delivery: string, gateway: string, installments: string, installments_providers: string} */
    public function all(?Organization $organization = null): array
    {
        $organization ??= $this->storefront->organization();

        return self::normalize($organization === null ? [] : (array) ($organization->payment_options ?? []));
    }

    /**
     * Medios que el cliente puede elegir hoy, en orden.
     *
     * @return list<PaymentMethod>
     */
    public function activeMethods(?Organization $organization = null): array
    {
        $options = $this->all($organization);

        return array_values(array_map(
            fn (string $value) => PaymentMethod::from($value),
            array_filter(self::SELECTABLE, fn (string $value) => $options[$value] === self::ACTIVE),
        ));
    }

    public function isActive(PaymentMethod $method, ?Organization $organization = null): bool
    {
        return in_array($method, $this->activeMethods($organization), true);
    }

    /** El medio por integrar se anuncia como «Pronto». */
    public function isAnnounced(string $key, ?Organization $organization = null): bool
    {
        return in_array($key, self::ANNOUNCED, true) && $this->all($organization)[$key] === self::SOON;
    }

    public function installmentProviders(?Organization $organization = null): string
    {
        return $this->all($organization)['installments_providers'];
    }

    /**
     * Completa y limpia lo guardado o lo que llega del formulario.
     *
     * @param  array<string, mixed>  $data
     * @return array{bank_transfer: string, cash_on_delivery: string, gateway: string, installments: string, installments_providers: string}
     */
    public static function normalize(array $data): array
    {
        $options = self::DEFAULTS;

        foreach (self::SELECTABLE as $key) {
            if (in_array($data[$key] ?? null, [self::ACTIVE, self::HIDDEN], true)) {
                $options[$key] = $data[$key];
            }
        }

        foreach (self::ANNOUNCED as $key) {
            if (in_array($data[$key] ?? null, [self::SOON, self::HIDDEN], true)) {
                $options[$key] = $data[$key];
            }
        }

        $providers = trim((string) ($data['installments_providers'] ?? ''));
        $options['installments_providers'] = $providers !== '' ? mb_substr($providers, 0, 80) : self::DEFAULTS['installments_providers'];

        return $options;
    }

    /** @param array<string, mixed> $data */
    public static function hasActiveMethod(array $data): bool
    {
        $options = self::normalize($data);

        return collect(self::SELECTABLE)->contains(fn (string $key) => $options[$key] === self::ACTIVE);
    }
}
