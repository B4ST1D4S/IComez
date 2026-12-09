<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatización de catálogo, pedidos y pagos (ADR-018):
 * - Publicación automática por categoría del proveedor y reglas de precio y agotado.
 * - Confirmación de existencia con el proveedor por enlace (nunca se confía en el catálogo).
 * - Guías de envío guardadas para trazabilidad y devoluciones.
 * - Datos de pago de la tienda, comprobantes del cliente y cobro del mensajero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_source_categories', function (Blueprint $table) {
            $table->boolean('auto_publish')->default(false)->comment('Publicar solo lo nuevo de esta categoría (con foto, categoría y precio sugerido)');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('auto_reprice_on_cost_increase')->default(true)->comment('Si sube el costo y el precio queda bajo el mínimo, sube al sugerido');
            $table->boolean('auto_pause_out_of_stock')->default(true)->comment('Marca agotado lo que el proveedor deja de publicar y lo reactiva al volver');
            $table->unsignedSmallInteger('supplier_confirmation_hours')->default(24)->comment('Vigencia del enlace de confirmación al proveedor');
            $table->string('bank_name', 60)->nullable();
            $table->string('bank_account_type', 20)->nullable();
            $table->string('bank_account_number', 30)->nullable();
            $table->string('bank_account_holder', 120)->nullable();
            $table->string('bank_account_document', 30)->nullable();
            $table->string('nequi_number', 15)->nullable();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('auto_paused_at')->nullable()->comment('Agotado automático por el proveedor; se reactiva solo al volver');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('stock_confirmation_mode', 10)->default('ask')->comment('ask = se le pregunta por enlace | api = se consulta su API y se confirma solo');
        });

        Schema::create('supplier_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('token', 64)->unique()->comment('Enlace de respuesta del proveedor (secreto)');
            $table->string('status', 20)->default('pending');
            $table->jsonb('items')->comment('Productos consultados: referencia, nombre, cantidad y respuesta');
            $table->timestamp('requested_at');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->string('responded_via', 10)->nullable()->comment('link | panel');
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('response_note')->nullable();
            $table->string('responder_ip', 45)->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'supplier_id']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('kind', 10)->default('outbound')->comment('outbound = envío al cliente | return = devolución');
            $table->string('carrier', 60);
            $table->string('tracking_number', 60);
            $table->string('guide_path')->comment('Foto o PDF de la guía en disco privado');
            $table->timestamp('shipped_at');
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'tracking_number']);
            $table->index(['order_id', 'kind']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('source', 10)->default('panel')->comment('panel | customer | courier');
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->bigInteger('cash_collected')->nullable()->comment('Efectivo que cobró el mensajero (contra entrega)');
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', fn (Blueprint $table) => $table->dropColumn('cash_collected'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('supplier_confirmations');
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('stock_confirmation_mode'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('auto_paused_at'));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn([
            'auto_reprice_on_cost_increase', 'auto_pause_out_of_stock', 'supplier_confirmation_hours', 'bank_name',
            'bank_account_type', 'bank_account_number', 'bank_account_holder', 'bank_account_document', 'nequi_number',
        ]));
        Schema::table('catalog_source_categories', fn (Blueprint $table) => $table->dropColumn('auto_publish'));
    }
};
