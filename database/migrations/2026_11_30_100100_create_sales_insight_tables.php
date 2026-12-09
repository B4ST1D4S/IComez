<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estadísticas y vendedores (ADR-017):
 * - store_visits: visitas a la tienda sin datos personales (huella diaria anónima).
 * - Enlace propio del vendedor (users.referral_code) y su % de comisión.
 * - orders.seller_id: vendedor al que se atribuye el pedido.
 * - seller_commissions: comisión por pedido con su estado (pendiente → por pagar → pagada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->date('visited_on');
            $table->string('visitor_hash', 32)->comment('Huella anónima del día; no identifica a la persona');
            $table->string('page_type', 20)->comment('home | catalog | category | product | other');
            $table->string('path', 191);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 60)->nullable()->comment('utm_source o dominio de origen');
            $table->boolean('is_mobile')->default(false);
            $table->timestamp('created_at');

            $table->unique(['organization_id', 'visited_on', 'visitor_hash', 'path']);
            $table->index(['organization_id', 'visited_on']);
            $table->index(['product_id', 'visited_on']);
            $table->index(['seller_id', 'visited_on']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 24)->nullable()->comment('Enlace del vendedor: /r/{código}');
            $table->decimal('commission_rate', 7, 4)->nullable()->comment('% de comisión propio; vacío = el de la organización');
            $table->unique(['organization_id', 'referral_code']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->decimal('default_commission_rate', 7, 4)->nullable()->comment('% de comisión de vendedores sobre los productos (sin envío)');
            $table->unsignedSmallInteger('referral_days')->default(30)->comment('Días que dura la atribución del enlace del vendedor');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('seller_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->index(['organization_id', 'seller_id']);
            $table->index(['organization_id', 'completed_at']);
        });

        Schema::create('seller_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->decimal('rate', 7, 4)->nullable()->comment('Se fija al crear; si estaba vacío se toma al causarse');
            $table->bigInteger('base_amount')->default(0)->comment('Productos menos descuentos, sin envío');
            $table->bigInteger('amount')->default(0);
            $table->timestamp('earned_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_reference')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'seller_id', 'status']);
        });

        DB::statement('ALTER TABLE seller_commissions ADD CONSTRAINT seller_commissions_amount_check CHECK (amount >= 0 AND base_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_commissions');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'completed_at']);
            $table->dropIndex(['organization_id', 'seller_id']);
            $table->dropConstrainedForeignId('seller_id');
        });
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn(['default_commission_rate', 'referral_days']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'referral_code']);
            $table->dropColumn(['referral_code', 'commission_rate']);
        });
        Schema::dropIfExists('store_visits');
    }
};
