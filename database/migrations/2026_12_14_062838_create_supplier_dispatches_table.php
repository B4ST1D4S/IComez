<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guías de despacho del proveedor (D-36). Cuando un proveedor despacha él mismo según el
 * método de pago (p. ej. contra entrega), cada pedido genera su guía con los datos de entrega,
 * lo que se cobra, el costo, el domicilio del proveedor y el recaudo que debe pagarle a IComez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->jsonb('dispatch_payment_methods')->nullable()->comment('Métodos de pago en que el proveedor despacha él mismo');
            $table->unsignedBigInteger('dispatch_fee')->nullable()->comment('Domicilio que cobra el proveedor por entrega');
            $table->string('dispatch_token', 64)->nullable()->unique()->comment('Enlace secreto de su mini módulo de guías');
        });

        Schema::create('supplier_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('payment_method', 30);
            $table->string('status', 20)->default('pending');
            $table->jsonb('items')->comment('[{order_item_id, product_id, reference, name, quantity, unit_price, line_total, unit_cost}]');
            $table->string('city', 120);
            $table->string('customer_name');
            $table->string('customer_phone', 20);
            $table->string('address');
            $table->string('neighborhood', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('company_name');
            $table->string('company_phone', 20)->nullable();
            $table->unsignedBigInteger('amount_to_collect')->comment('Lo que cobra al cliente (productos + envío que le corresponda)');
            $table->unsignedBigInteger('shipping_charged')->default(0)->comment('Envío que pagó el cliente incluido en lo que se cobra');
            $table->unsignedBigInteger('products_cost')->default(0)->comment('Costo de los productos al proveedor');
            $table->unsignedBigInteger('delivery_fee')->default(0)->comment('Domicilio que cobra el proveedor');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('whatsapp_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('last_note', 500)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('settled_at')->nullable()->comment('El proveedor le pagó a IComez lo recaudado');
            $table->string('settlement_reference')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('history')->nullable()->comment('[{at, from, to, by, via, note}]');
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
            $table->unique(['order_id', 'supplier_id']);
            $table->index(['organization_id', 'status']);
            $table->index(['supplier_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_dispatches');
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn(['dispatch_payment_methods', 'dispatch_fee', 'dispatch_token']));
    }
};
