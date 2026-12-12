<?php

namespace App\Domain\Sellers;

use App\Domain\Orders\OrderRuleException;
use App\Enums\CommissionBasis;
use App\Enums\CommissionStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\SellerCommission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Comisiones de vendedores (ADR-017), automáticas de punta a punta:
 * - Al crearse un pedido con vendedor nace la comisión «Pedido en curso» con el % y la
 *   base (sobre la venta o sobre la ganancia, D-33) vigentes.
 * - Al completarse el pedido pasa a «Por pagar» con la base final liquidada por
 *   CommissionLiquidation, aunque se hayan sumado productos después.
 * - Si después se registra el costo real de mensajería, la comisión «Por pagar» se reliquida.
 * - Al cancelarse el pedido se anula.
 * - «Pagada» la marca quien tenga el permiso commissions.manage, con su referencia.
 */
class SellerCommissions
{
    public function __construct(private SellerReferrals $referrals, private CommissionLiquidation $liquidation) {}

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
            'basis' => $order->organization->commission_basis,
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
            $liquidation = $this->liquidation->liquidate($order, $commission->basis);

            $commission->forceFill([
                'status' => CommissionStatus::Earned,
                'rate' => $rate,
                'base_amount' => $liquidation['base'],
                'breakdown' => $liquidation['breakdown'],
                'amount' => self::amount($liquidation['base'], $rate),
                'earned_at' => now(),
            ])->save();
        }

        if ($order->status === OrderStatus::Cancelled && $commission->status->canTransitionTo(CommissionStatus::Cancelled)) {
            $commission->forceFill(['status' => CommissionStatus::Cancelled, 'note' => 'Pedido cancelado'])->save();
        }
    }

    /**
     * Base y comisión: las liquidadas si ya se causó; si el pedido sigue en curso, una
     * estimación con los datos de hoy.
     *
     * @return array{base: int, amount: int}
     */
    public function estimate(SellerCommission $commission): array
    {
        if ($commission->status !== CommissionStatus::Pending) {
            return ['base' => $commission->base_amount, 'amount' => $commission->amount];
        }

        $base = $this->liquidation->liquidate($commission->order, $commission->basis)['base'];

        return ['base' => $base, 'amount' => self::amount($base, $commission->rate ?? $this->referrals->rateFor($commission->seller))];
    }

    /**
     * Registra el costo real de mensajería del pedido (lo que pagó la tienda) y reliquida
     * la comisión si aún no se ha pagado. Vacío = se estima con la tarifa de la zona.
     */
    public function registerShippingCost(Order $order, ?int $cost, User $by): void
    {
        if (! $by->can('orders.manage') || ! $by->can('offers.view_costs')) {
            throw new OrderRuleException('No tienes permiso para registrar el costo de mensajería.');
        }

        if ($cost !== null && $cost < 0) {
            throw new OrderRuleException('El costo de mensajería no puede ser negativo.');
        }

        DB::transaction(function () use ($order, $cost): void {
            $order->forceFill(['shipping_cost' => $cost])->save();

            $commission = SellerCommission::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($commission?->status === CommissionStatus::Earned) {
                $liquidation = $this->liquidation->liquidate($order->fresh() ?? $order, $commission->basis);
                $commission->forceFill([
                    'base_amount' => $liquidation['base'],
                    'breakdown' => $liquidation['breakdown'],
                    'amount' => self::amount($liquidation['base'], $commission->rate),
                ])->save();
            }
        });
    }

    /**
     * Vista previa del recálculo: cuántas comisiones cambian y el total antes y después.
     *
     * @param  iterable<SellerCommission>  $commissions
     * @return array{count: int, changed: int, before: int, after: int}
     */
    public function previewRecalculation(iterable $commissions, bool $useCurrentBasis): array
    {
        $preview = ['count' => 0, 'changed' => 0, 'before' => 0, 'after' => 0];

        foreach ($commissions as $commission) {
            if (! self::isRecalculable($commission)) {
                continue;
            }

            $before = $this->estimate($commission)['amount'];
            $after = $this->recalculated($commission, $useCurrentBasis)['amount'];
            $preview['count']++;
            $preview['changed'] += $before !== $after || $commission->rate !== $this->referrals->rateFor($commission->seller) ? 1 : 0;
            $preview['before'] += $before;
            $preview['after'] += $after;
        }

        return $preview;
    }

    /**
     * Recalcula comisiones «Pedido en curso» y «Por pagar» con el % actual del vendedor (o el
     * general) y, si se pide, con la base actual de la organización. Pagadas y anuladas nunca
     * se tocan. Cada comisión cambiada deja una nota con quién, cuándo y de qué % a qué %.
     *
     * @param  iterable<SellerCommission>  $commissions
     * @return array{changed: int, before: int, after: int}
     */
    public function recalculate(iterable $commissions, User $by, bool $useCurrentBasis): array
    {
        if (! $by->can('commissions.manage')) {
            throw new OrderRuleException('No tienes permiso para recalcular comisiones.');
        }

        return DB::transaction(function () use ($commissions, $by, $useCurrentBasis): array {
            $result = ['changed' => 0, 'before' => 0, 'after' => 0];

            foreach ($commissions as $commission) {
                $locked = SellerCommission::query()->with(['order', 'seller.organization'])->lockForUpdate()->find($commission->id);

                if ($locked === null || ! self::isRecalculable($locked)) {
                    continue;
                }

                $before = $this->estimate($locked)['amount'];
                $new = $this->recalculated($locked, $useCurrentBasis);

                if ($before === $new['amount'] && $locked->rate === $new['rate'] && $locked->basis === $new['basis']) {
                    continue;
                }

                $note = sprintf(
                    'Recalculada el %s por %s: %s → %s%s',
                    now()->timezone('America/Bogota')->format('d/m/Y H:i'),
                    $by->name,
                    self::rateLabel($locked->rate),
                    self::rateLabel($new['rate']),
                    $locked->basis !== $new['basis'] ? ' · '.mb_strtolower($new['basis']->getLabel()) : '',
                );

                $changes = [
                    'rate' => $new['rate'],
                    'basis' => $new['basis'],
                    'note' => trim(($locked->note !== null ? $locked->note."\n" : '').$note),
                ];

                if ($locked->status === CommissionStatus::Earned) {
                    $changes += ['base_amount' => $new['base'], 'breakdown' => $new['breakdown'], 'amount' => $new['amount']];
                }

                $locked->forceFill($changes)->save();
                $result['changed']++;
                $result['before'] += $before;
                $result['after'] += $new['amount'];
            }

            return $result;
        });
    }

    /** Solo se recalculan las que aún no se pagan ni se anulan. */
    public static function isRecalculable(SellerCommission $commission): bool
    {
        return in_array($commission->status, [CommissionStatus::Pending, CommissionStatus::Earned], true);
    }

    /**
     * Valores de la comisión con el % actual y la base elegida (sin guardar).
     *
     * @return array{rate: ?string, basis: CommissionBasis, base: int, breakdown: array<string, int|string|bool|null>, amount: int}
     */
    private function recalculated(SellerCommission $commission, bool $useCurrentBasis): array
    {
        $rate = $this->referrals->rateFor($commission->seller);
        $basis = $useCurrentBasis ? ($commission->order->organization->commission_basis ?? $commission->basis) : $commission->basis;
        $liquidation = $this->liquidation->liquidate($commission->order, $basis);

        return [
            'rate' => $rate,
            'basis' => $basis,
            'base' => $liquidation['base'],
            'breakdown' => $liquidation['breakdown'],
            'amount' => self::amount($liquidation['base'], $rate),
        ];
    }

    private static function rateLabel(?string $rate): string
    {
        return $rate === null ? 'sin %' : rtrim(rtrim($rate, '0'), '.').' %';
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
