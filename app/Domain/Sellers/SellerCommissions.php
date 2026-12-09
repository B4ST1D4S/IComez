<?php

namespace App\Domain\Sellers;

use App\Domain\Orders\OrderRuleException;
use App\Enums\CommissionStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\SellerCommission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Comisiones de vendedores (ADR-017), automáticas de punta a punta:
 * - Al crearse un pedido con vendedor nace la comisión «Pedido en curso» con el % vigente.
 * - Al completarse el pedido pasa a «Por pagar» con la base final (productos menos
 *   descuentos, sin envío), aunque se hayan sumado productos después.
 * - Al cancelarse el pedido se anula.
 * - «Pagada» la marca quien tenga el permiso commissions.manage, con su referencia.
 */
class SellerCommissions
{
    public function __construct(private SellerReferrals $referrals) {}

    /** Abre la comisión de un pedido recién creado con vendedor. */
    public function open(Order $order): ?SellerCommission
    {
        if ($order->seller_id === null) {
            return null;
        }

        $seller = User::query()->findOrFail($order->seller_id);

        $commission = new SellerCommission;
        $commission->forceFill([
            'organization_id' => $order->organization_id,
            'order_id' => $order->id,
            'seller_id' => $seller->id,
            'rate' => $this->referrals->rateFor($seller),
        ])->save();

        return $commission;
    }

    /** Ajusta la comisión al estado comercial del pedido (lo llama ChangeOrderStatus). */
    public function syncWithOrder(Order $order): void
    {
        $commission = SellerCommission::query()->where('order_id', $order->id)->lockForUpdate()->first();

        if ($commission === null) {
            return;
        }

        if ($order->status === OrderStatus::Completed && $commission->status->canTransitionTo(CommissionStatus::Earned)) {
            $rate = $commission->rate ?? $this->referrals->rateFor($commission->seller);
            $base = max(0, $order->subtotal - $order->discount_total);

            $commission->forceFill([
                'status' => CommissionStatus::Earned,
                'rate' => $rate,
                'base_amount' => $base,
                'amount' => self::amount($base, $rate),
                'earned_at' => now(),
            ])->save();
        }

        if ($order->status === OrderStatus::Cancelled && $commission->status->canTransitionTo(CommissionStatus::Cancelled)) {
            $commission->forceFill(['status' => CommissionStatus::Cancelled, 'note' => 'Pedido cancelado'])->save();
        }
    }

    /**
     * Marca como pagadas las comisiones «Por pagar». Las demás se ignoran.
     *
     * @param  iterable<SellerCommission>  $commissions
     * @return int Comisiones pagadas.
     */
    public function markPaid(iterable $commissions, User $by, ?string $reference): int
    {
        if (! $by->can('commissions.manage')) {
            throw new OrderRuleException('No tienes permiso para pagar comisiones.');
        }

        return DB::transaction(function () use ($commissions, $by, $reference): int {
            $paid = 0;

            foreach ($commissions as $commission) {
                if (! $commission->status->canTransitionTo(CommissionStatus::Paid)) {
                    continue;
                }

                $commission->forceFill([
                    'status' => CommissionStatus::Paid,
                    'paid_at' => now(),
                    'paid_by' => $by->id,
                    'payment_reference' => filled($reference) ? trim((string) $reference) : null,
                ])->save();
                $paid++;
            }

            return $paid;
        });
    }

    /**
     * Asigna o quita el vendedor de un pedido desde el panel (pedidos de WhatsApp que
     * llegaron por un vendedor). No se puede si la comisión ya se pagó.
     */
    public function assignSeller(Order $order, ?User $seller, User $by): void
    {
        if (! $by->can('orders.manage')) {
            throw new OrderRuleException('No tienes permiso para cambiar el vendedor del pedido.');
        }

        if ($seller !== null && ! $seller->hasRole('seller')) {
            throw new OrderRuleException('El usuario elegido no es vendedor.');
        }

        DB::transaction(function () use ($order, $seller): void {
            $commission = SellerCommission::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($commission !== null && in_array($commission->status, [CommissionStatus::Paid, CommissionStatus::Earned], true)) {
                throw new OrderRuleException('La comisión de este pedido ya se causó o se pagó; no se puede cambiar el vendedor.');
            }

            $commission?->delete();
            $order->forceFill(['seller_id' => $seller?->id])->save();

            if ($seller !== null && $order->status !== OrderStatus::Cancelled) {
                $this->open($order);

                if ($order->status === OrderStatus::Completed) {
                    $this->syncWithOrder($order);
                }
            }
        });
    }

    /** Comisión en pesos enteros: base × % / 100, hacia abajo (ADR-005). */
    public static function amount(int $base, ?string $rate): int
    {
        if ($rate === null || $base <= 0) {
            return 0;
        }

        return (int) bcdiv(bcmul((string) $base, $rate, 4), '100', 0);
    }
}
