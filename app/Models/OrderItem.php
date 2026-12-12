<?php

namespace App\Models;

use App\Enums\FulfillmentSource;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea del pedido con copia de nombre, SKU y precio al momento de la compra.
 * unit_cost es confidencial: solo se muestra con el permiso offers.view_costs.
 * Solo se crea desde App\Domain\Orders\Actions\PlaceOrder (sin asignación masiva).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property ?int $product_id
 * @property ?int $product_variant_id
 * @property string $product_name
 * @property ?string $variant_name
 * @property string $sku
 * @property int $quantity
 * @property int $unit_price
 * @property int $line_total
 * @property string $tax_rate
 * @property int $tax_amount
 * @property FulfillmentSource $fulfillment_source
 * @property ?int $supplier_offer_id
 * @property ?int $unit_cost
 * @property ?int $unit_expenses Gastos fijos por unidad al vender (flete, empaque, pasarela fija, envío incluido, otros)
 * @property ?string $expense_percent Gastos % sobre la venta al vender (pasarela + otros)
 * @property-read Order $order
 * @property-read ?ProductVariant $variant
 * @property-read ?SupplierOffer $supplierOffer
 */
class OrderItem extends Model
{
    use BelongsToOrganization;

    protected $hidden = ['unit_cost', 'unit_expenses', 'expense_percent', 'supplier_offer_id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'line_total' => 'integer',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'integer',
            'unit_cost' => 'integer',
            'unit_expenses' => 'integer',
            'expense_percent' => 'decimal:4',
            'fulfillment_source' => FulfillmentSource::class,
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<SupplierOffer, $this> */
    public function supplierOffer(): BelongsTo
    {
        return $this->belongsTo(SupplierOffer::class);
    }

    public function displayName(): string
    {
        return $this->variant_name ? "{$this->product_name} — {$this->variant_name}" : $this->product_name;
    }

    /** Abreviatura del proveedor de esta línea (VTC_01), para saber a quién pedirla. */
    public function supplierShortCode(): ?string
    {
        return $this->supplierOffer?->supplier?->short_code;
    }
}
