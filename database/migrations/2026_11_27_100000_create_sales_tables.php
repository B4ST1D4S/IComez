<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas v1 (secciones 15 y 16, ADR-007): zonas de envío parametrizables (D-17),
 * clientes, pedidos con estados independientes, líneas, historial de estados y pagos.
 * Dinero en pesos enteros (ADR-005).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name')->comment('Municipio o zona, ej. Cali, Jamundí');
            $table->bigInteger('fee')->default(0)->comment('Costo de envío al cliente');
            $table->bigInteger('free_shipping_from')->nullable()->comment('Subtotal desde el cual el envío es gratis');
            $table->string('delivery_estimate')->nullable()->comment('Texto para el cliente, ej. «24 a 48 horas»');
            $table->boolean('allows_cash_on_delivery')->default(true);
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('phone', 15)->comment('57 + 10 dígitos');
            $table->string('email')->nullable();
            $table->string('document_number', 20)->nullable();
            $table->timestamp('data_consent_at')->nullable()->comment('Autorización de tratamiento de datos (Ley 1581)');
            $table->string('data_consent_version', 20)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
            $table->unique(['organization_id', 'phone']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('channel', 20)->default('web');

            // Estados independientes (sección 15.1)
            $table->string('status', 20)->default('pending');
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('logistics_status', 20)->default('pending_dispatch');
            $table->string('payment_method', 20);

            // Datos de entrega (copia al momento del pedido)
            $table->string('customer_name');
            $table->string('customer_phone', 15);
            $table->string('customer_email')->nullable();
            $table->foreignId('shipping_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('shipping_zone_name');
            $table->string('address');
            $table->string('neighborhood')->nullable();
            $table->string('address_details')->nullable();
            $table->text('customer_notes')->nullable();
            $table->text('internal_notes')->nullable();

            // Totales (IVA incluido en los precios)
            $table->bigInteger('subtotal');
            $table->bigInteger('discount_total')->default(0);
            $table->bigInteger('shipping_fee')->default(0);
            $table->bigInteger('tax_total')->default(0)->comment('IVA incluido en el total (informativo)');
            $table->bigInteger('total');

            // Seguimiento y trazabilidad
            $table->string('tracking_token', 64)->unique();
            $table->timestamp('data_consent_at')->nullable();
            $table->string('data_consent_version', 20)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('placed_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'placed_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('variant_name')->nullable();
            $table->string('sku', 40);
            $table->unsignedInteger('quantity');
            $table->bigInteger('unit_price')->comment('Precio al público con IVA');
            $table->bigInteger('line_total');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->string('fulfillment_source', 20);
            $table->foreignId('supplier_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('unit_cost')->nullable()->comment('Costo por unidad al momento del pedido (confidencial)');
            $table->timestamps();
        });

        Schema::create('order_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('dimension', 20)->comment('commercial | payment | logistics');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at');

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->bigInteger('amount');
            $table->string('reference')->nullable()->comment('Número de transacción o comprobante');
            $table->string('evidence_path')->nullable()->comment('Comprobante en disco privado');
            $table->string('status', 20)->default('pending_review');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
        });

        DB::statement('ALTER TABLE shipping_zones ADD CONSTRAINT shipping_zones_fee_check CHECK (fee >= 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_check CHECK (total >= 0 AND subtotal >= 0 AND shipping_fee >= 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_status_changes');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('shipping_zones');
    }
};
