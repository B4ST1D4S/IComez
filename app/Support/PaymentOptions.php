<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Organization;
use Illuminate\Support\Str;

/**
 * Medios de pago que el administrador decide mostrar en la tienda (Configuración comercial):
 *
 * - Transferencia o Nequi y Contra entrega: «Activa» u «Oculta».
 * - Pago en línea y Paga a cuotas (Addi, Sistecrédito…): «Pronto» (anuncio, no se puede elegir)
 *   u «Oculta». Pasarán a «Activa» cuando estén integrados.
 *
 * - Medios propios (D-56): el administrador crea los que quiera (por ejemplo «Sistema de separado»)
 *   con nombre, explicación y si está activo. En el pedido quedan como 'custom' + su nombre; en la
 *   tienda se eligen con el valor «custom:clave».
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

    /** Prefijo del valor de un medio propio en la tienda: «custom:separado». */
    public const CUSTOM_PREFIX = 'custom:';

    public const MAX_CUSTOM = 10;

    public const DEFAULTS = [
        'bank_transfer' => self::ACTIVE,
        'cash_on_delivery' => self::ACTIVE,
        'gateway' => self::SOON,
        'installments' => self::SOON,
        'installments_providers' => 'Addi, Sistecrédito',
        'custom' => [],
    ];

    public function __construct(private Storefront $storefront) {}

    /** @return array{bank_transfer: string, cash_on_delivery: string, gateway: string, installments: string, installments_providers: string, custom: list<array{key: string, name: string, description: string, active: bool}>} */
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
        if ($method === PaymentMethod::Custom) {
            return $this->activeCustom($organization) !== [];
        }

        return in_array($method, $this->activeMethods($organization), true);
    }

    /**
     * Medios propios activos (D-56).
     *
     * @return list<array{key: string, name: string, description: string, active: bool}>
     */
    public function activeCustom(?Organization $organization = null): array
    {
        return array_values(array_filter($this->all($organization)['custom'], fn (array $method) => $method['active']));
    }

    /** @return ?array{key: string, name: string, description: string, active: bool} */
    public function customMethod(string $key, ?Organization $organization = null): ?array
    {
        foreach ($this->activeCustom($organization) as $method) {
            if ($method['key'] === $key) {
                return $method;
            }
        }

        return null;
    }

    /**
     * Todas las opciones que el cliente puede elegir hoy, en orden: las de siempre y luego las propias.
     *
     * @return list<array{value: string, method: PaymentMethod, name: ?string, label: string, hint: string, description: string}>
     */
    public function choices(?Organization $organization = null): array
    {
        $choices = array_map(fn (PaymentMethod $method) => [
            'value' => $method->value,
            'method' => $method,
            'name' => null,
            'label' => $method->getLabel(),
            'hint' => $method->checkoutHint(),
            'description' => $method->customerDescription(),
        ], $this->activeMethods($organization));

        foreach ($this->activeCustom($organization) as $custom) {
            $choices[] = [
                'value' => self::CUSTOM_PREFIX.$custom['key'],
                'method' => PaymentMethod::Custom,
                'name' => $custom['name'],
                'label' => $custom['name'],
                'hint' => $custom['description'] !== '' ? $custom['description'] : PaymentMethod::Custom->checkoutHint(),
                'description' => $custom['description'] !== '' ? $custom['description'] : PaymentMethod::Custom->customerDescription(),
            ];
        }

        return $choices;
    }

    /**
     * Traduce lo que eligió el cliente («bank_transfer», «custom:separado») a método + nombre,
     * o null si no está disponible.
     *
     * @return ?array{method: PaymentMethod, name: ?string}
     */
    public function resolve(string $value, ?Organization $organization = null): ?array
    {
        foreach ($this->choices($organization) as $choice) {
            if ($choice['value'] === $value) {
                return ['method' => $choice['method'], 'name' => $choice['name']];
            }
        }

        return null;
    }

    /**
     * Opciones del panel (pedidos por WhatsApp o en persona, cambio de método): las de siempre,
     * efectivo y los medios propios activos.
     *
     * @return array<string, string>
     */
    public function panelOptions(?Organization $organization = null): array
    {
        $options = collect([PaymentMethod::BankTransfer, PaymentMethod::CashOnDelivery, PaymentMethod::Cash])
            ->mapWithKeys(fn (PaymentMethod $method) => [$method->value => $method->getLabel()])
            ->all();

        foreach ($this->activeCustom($organization) as $custom) {
            $options[self::CUSTOM_PREFIX.$custom['key']] = $custom['name'];
        }

        return $options;
    }

    /**
     * Traduce una opción del panel a método + nombre.
     *
     * @return array{method: PaymentMethod, name: ?string}
     */
    public function resolveForPanel(string $value, ?Organization $organization = null): array
    {
        if (str_starts_with($value, self::CUSTOM_PREFIX)) {
            $custom = $this->customMethod(substr($value, strlen(self::CUSTOM_PREFIX)), $organization);

            return ['method' => PaymentMethod::Custom, 'name' => $custom['name'] ?? null];
        }

        return ['method' => PaymentMethod::from($value), 'name' => null];
    }

    /** Valor de la opción para un método y nombre guardados en un pedido. */
    public function valueFor(PaymentMethod $method, ?string $name, ?Organization $organization = null): string
    {
        if ($method !== PaymentMethod::Custom) {
            return $method->value;
        }

        foreach ($this->activeCustom($organization) as $custom) {
            if ($custom['name'] === $name) {
                return self::CUSTOM_PREFIX.$custom['key'];
            }
        }

        return $method->value;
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
     * @return array{bank_transfer: string, cash_on_delivery: string, gateway: string, installments: string, installments_providers: string, custom: list<array{key: string, name: string, description: string, active: bool}>}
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
        $options['custom'] = self::normalizeCustom(is_array($data['custom'] ?? null) ? $data['custom'] : []);

        return $options;
    }

    /**
     * Limpia los medios propios: con nombre, sin repetir, clave estable (se crea del nombre la
     * primera vez y no cambia si lo renombran).
     *
     * @param  array<mixed>  $items
     * @return list<array{key: string, name: string, description: string, active: bool}>
     */
    private static function normalizeCustom(array $items): array
    {
        $clean = [];
        $keys = [];

        foreach ($items as $item) {
            if (! is_array($item) || count($clean) >= self::MAX_CUSTOM) {
                continue;
            }

            $name = mb_substr(trim((string) ($item['name'] ?? '')), 0, 40);

            if ($name === '') {
                continue;
            }

            $key = Str::slug((string) ($item['key'] ?? '')) ?: (Str::slug($name) ?: 'medio');
            $key = mb_substr($key, 0, 30);
            $base = $key;

            for ($n = 2; in_array($key, $keys, true); $n++) {
                $key = $base.'-'.$n;
            }

            $keys[] = $key;
            $clean[] = [
                'key' => $key,
                'name' => $name,
                'description' => mb_substr(trim((string) ($item['description'] ?? '')), 0, 200),
                'active' => (bool) ($item['active'] ?? true),
            ];
        }

        return $clean;
    }

    /** @param array<string, mixed> $data */
    public static function hasActiveMethod(array $data): bool
    {
        $options = self::normalize($data);

        return collect(self::SELECTABLE)->contains(fn (string $key) => $options[$key] === self::ACTIVE)
            || collect($options['custom'])->contains(fn (array $method) => $method['active']);
    }
}
