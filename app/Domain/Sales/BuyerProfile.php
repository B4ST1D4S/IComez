<?php

namespace App\Domain\Sales;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Datos de compra recordados para comprar en un toque (ADR-013): zona de entrega,
 * contacto y dirección. Viven en la sesión y, solo si el cliente marca «Recordar mis
 * datos en este dispositivo», en una cookie cifrada por 180 días. No se guardan
 * datos de pago. También guarda el pedido abierto al que se pueden sumar productos y los
 * enlaces de seguimiento de los pedidos hechos (o abiertos) en este dispositivo, para avisar
 * desde el rayo de los que siguen en curso aunque se hayan hecho sin cuenta.
 */
class BuyerProfile
{
    public const COOKIE = 'icomez_buyer';

    private const COOKIE_MINUTES = 60 * 24 * 180;

    private const SESSION_KEY = 'store.buyer';

    private const OPEN_ORDER_KEY = 'store.open_order';

    /** Cookie cifrada con los enlaces de seguimiento recientes del dispositivo. */
    public const ORDERS_COOKIE = 'icomez_orders';

    private const ORDERS_KEY = 'store.recent_orders';

    private const MAX_RECENT_ORDERS = 10;

    /** Campos que se pueden recordar (nunca costos, pagos ni contraseñas). */
    public const FIELDS = ['name', 'phone', 'email', 'zoneId', 'address', 'neighborhood', 'addressDetails', 'paymentMethod', 'consentVersion'];

    public function __construct(private Session $session, private Request $request) {}

    /** @return array<string, string|int> */
    public function data(): array
    {
        $data = $this->session->get(self::SESSION_KEY);

        if (! is_array($data)) {
            $data = $this->fromCookie();
        }

        return array_filter(
            array_intersect_key($data, array_flip(self::FIELDS)),
            fn ($value) => is_string($value) || is_int($value),
        );
    }

    public function get(string $field): string|int|null
    {
        return $this->data()[$field] ?? null;
    }

    public function zoneId(): ?int
    {
        $zoneId = $this->get('zoneId');

        return is_numeric($zoneId) ? (int) $zoneId : null;
    }

    /** Zona elegida en «Entregar en» (se recuerda en el dispositivo solo si ya había datos recordados). */
    public function setZone(int $zoneId): void
    {
        $this->store(array_merge($this->data(), ['zoneId' => $zoneId]), $this->isRememberedOnDevice());
    }

    /**
     * @param  array<string, string|int|null>  $data
     */
    public function remember(array $data, bool $onDevice): void
    {
        $this->store(array_filter($data, fn ($value) => $value !== null && $value !== ''), $onDevice);
    }

    public function isRememberedOnDevice(): bool
    {
        $flag = $this->session->get(self::SESSION_KEY.'_device');

        return is_bool($flag) ? $flag : $this->request->cookies->has(self::COOKIE);
    }

    /** Borra los datos recordados de la sesión y del dispositivo. */
    public function forget(): void
    {
        $this->session->forget([self::SESSION_KEY, self::SESSION_KEY.'_device']);
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public function openOrderToken(): ?string
    {
        $token = $this->session->get(self::OPEN_ORDER_KEY);

        return is_string($token) ? $token : null;
    }

    public function setOpenOrder(string $trackingToken): void
    {
        $this->session->put(self::OPEN_ORDER_KEY, $trackingToken);
    }

    public function clearOpenOrder(): void
    {
        $this->session->forget(self::OPEN_ORDER_KEY);
    }

    /**
     * Enlaces de seguimiento de los pedidos de este dispositivo, del más reciente al más antiguo.
     *
     * @return list<string>
     */
    public function recentOrderTokens(): array
    {
        $tokens = $this->session->get(self::ORDERS_KEY);

        if (! is_array($tokens)) {
            $raw = $this->request->cookie(self::ORDERS_COOKIE);
            $tokens = is_string($raw) ? (json_decode($raw, true) ?? []) : [];
        }

        return array_values(array_filter(
            is_array($tokens) ? $tokens : [],
            fn ($token) => is_string($token) && strlen($token) === 48 && ctype_alnum($token),
        ));
    }

    /** Recuerda el pedido en el dispositivo (sesión + cookie cifrada por 180 días). */
    public function rememberOrder(string $trackingToken): void
    {
        $tokens = $this->recentOrderTokens();

        if (($tokens[0] ?? null) === $trackingToken) {
            return;
        }

        $tokens = array_slice(array_values(array_unique([$trackingToken, ...$tokens])), 0, self::MAX_RECENT_ORDERS);

        $this->session->put(self::ORDERS_KEY, $tokens);
        Cookie::queue(Cookie::make(self::ORDERS_COOKIE, (string) json_encode($tokens), self::COOKIE_MINUTES, '/', null, null, true, false, 'lax'));
    }

    /** @param array<string, string|int> $data */
    private function store(array $data, bool $onDevice): void
    {
        $this->session->put(self::SESSION_KEY, $data);
        $this->session->put(self::SESSION_KEY.'_device', $onDevice);

        if ($onDevice) {
            Cookie::queue(Cookie::make(self::COOKIE, (string) json_encode($data), self::COOKIE_MINUTES, '/', null, null, true, false, 'lax'));
        } elseif ($this->request->cookies->has(self::COOKIE)) {
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
    }

    /** @return array<string, mixed> */
    private function fromCookie(): array
    {
        $raw = $this->request->cookie(self::COOKIE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
