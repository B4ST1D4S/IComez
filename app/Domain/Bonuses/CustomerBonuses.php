<?php

namespace App\Domain\Bonuses;

use App\Domain\Orders\OrderRuleException;
use App\Enums\BonusStatus;
use App\Models\Customer;
use App\Models\CustomerBonus;
use App\Models\Order;
use App\Models\Organization;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bonos de descuento de clientes (D-55). Reglas en un solo lugar:
 *  - Se dan solo a clientes con cuenta en la tienda (así nadie usa el bono de otro con su celular).
 *  - Valor fijo en pesos; se descuenta de los productos, nunca del envío; uno por pedido.
 *  - Al usarlo queda ligado al pedido; si el pedido se cancela, vuelve a estar disponible.
 *  - Anular es definitivo y queda en el historial (auditoría).
 */
class CustomerBonuses
{
    public const MAX_AMOUNT = 5_000_000;

    /**
     * Da un bono a cada cliente con cuenta de la lista. Los que no tienen cuenta se omiten.
     *
     * @param  iterable<Customer>  $customers
     * @return int Bonos creados
     */
    public function grant(iterable $customers, int $amount, ?int $minPurchase, ?Carbon $expiresAt, ?string $reason, ?User $by): int
    {
        if ($by !== null && ! $by->can('bonuses.manage')) {
            throw new OrderRuleException('No tienes permiso para dar bonos.');
        }

        if ($amount < 1_000 || $amount > self::MAX_AMOUNT) {
            throw new OrderRuleException('El bono debe ser de $1.000 o más.');
        }

        if ($minPurchase !== null && $minPurchase < 0) {
            throw new OrderRuleException('La compra mínima no es válida.');
        }

        if ($expiresAt !== null && $expiresAt->isPast()) {
            throw new OrderRuleException('La fecha de vencimiento ya pasó.');
        }

        $created = 0;

        DB::transaction(function () use ($customers, $amount, $minPurchase, $expiresAt, $reason, $by, &$created): void {
            foreach ($customers as $customer) {
                if (! $customer->user()->exists()) {
                    continue;
                }

                $customer->bonuses()->create([
                    'amount' => $amount,
                    'min_purchase' => $minPurchase ?: null,
                    'expires_at' => $expiresAt,
                    'reason' => $reason !== null ? mb_substr(trim($reason), 0, 120) : null,
                    'created_by' => $by?->id,
                ]);
                $created++;
            }
        });

        return $created;
    }

    /** Bono de bienvenida al registrarse, si está configurado (Configuración comercial). */
    public function grantWelcome(Customer $customer, Organization $organization): ?CustomerBonus
    {
        $amount = (int) $organization->welcome_bonus_amount;

        if ($amount <= 0 || $customer->bonuses()->where('reason', 'Bono de bienvenida')->exists()) {
            return null;
        }

        return $customer->bonuses()->create([
            'amount' => $amount,
            'min_purchase' => $organization->welcome_bonus_min_purchase ?: null,
            'expires_at' => $organization->welcome_bonus_days ? now()->addDays($organization->welcome_bonus_days)->endOfDay() : null,
            'reason' => 'Bono de bienvenida',
        ]);
    }

    /**
     * Bonos que el cliente puede usar, el de mayor valor primero.
     *
     * @return Collection<int, CustomerBonus>
     */
    public function usableFor(?int $customerId): Collection
    {
        return $customerId === null
            ? new Collection
            : CustomerBonus::query()->where('customer_id', $customerId)->usable()->orderByDesc('amount')->orderBy('expires_at')->get();
    }

    /** El mejor bono que aplica a una compra de este valor en productos. */
    public function bestFor(?int $customerId, int $subtotal): ?CustomerBonus
    {
        return $this->usableFor($customerId)->first(fn (CustomerBonus $bonus) => $bonus->appliesTo($subtotal));
    }

    /**
     * Usa el bono en un pedido nuevo (dentro de la transacción del pedido). Devuelve el descuento.
     */
    public function redeem(int $bonusId, Customer $customer, Order $order, int $subtotal): int
    {
        $bonus = CustomerBonus::query()->whereKey($bonusId)->lockForUpdate()->first();

        if ($bonus === null || $bonus->customer_id !== $customer->id) {
            throw new OrderRuleException('Ese bono no es de tu cuenta.');
        }

        if (! $bonus->appliesTo($subtotal)) {
            throw new OrderRuleException($bonus->isExpired() || $bonus->status !== BonusStatus::Available
                ? 'Tu bono ya no está disponible. Revisa el total e intenta de nuevo.'
                : 'Tu bono es para compras desde '.Money::format((int) $bonus->min_purchase).'.');
        }

        $bonus->forceFill(['status' => BonusStatus::Used, 'order_id' => $order->id, 'used_at' => now()])->save();

        return $bonus->discountFor($subtotal);
    }

    /** Pedido cancelado: su bono vuelve a quedar disponible para el cliente. */
    public function release(Order $order): void
    {
        CustomerBonus::query()->where('order_id', $order->id)->where('status', BonusStatus::Used->value)->lockForUpdate()->get()
            ->each(fn (CustomerBonus $bonus) => $bonus->forceFill(['status' => BonusStatus::Available, 'order_id' => null, 'used_at' => null])->save());
    }

    public function cancel(CustomerBonus $bonus, User $by): void
    {
        if (! $by->can('bonuses.manage')) {
            throw new OrderRuleException('No tienes permiso para anular bonos.');
        }

        if (! $bonus->status->canTransitionTo(BonusStatus::Cancelled)) {
            throw new OrderRuleException('Solo se anulan bonos disponibles.');
        }

        $bonus->forceFill(['status' => BonusStatus::Cancelled, 'cancelled_at' => now()])->save();
    }
}
