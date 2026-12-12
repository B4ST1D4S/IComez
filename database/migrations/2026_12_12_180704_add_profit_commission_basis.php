<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comisión de vendedores sobre la ganancia (ADR-017, D-33): la organización elige la base,
 * cada línea del pedido guarda los gastos vigentes al venderse, el pedido guarda el costo
 * real de mensajería y cada comisión guarda su base y el detalle de la liquidación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('commission_basis', 20)->default('sale');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_expenses')->nullable();
            $table->decimal('expense_percent', 7, 4)->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('shipping_cost')->nullable();
        });

        Schema::table('seller_commissions', function (Blueprint $table) {
            $table->string('basis', 20)->default('sale');
            $table->json('breakdown')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seller_commissions', fn (Blueprint $table) => $table->dropColumn(['basis', 'breakdown']));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('shipping_cost'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn(['unit_expenses', 'expense_percent']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('commission_basis'));
    }
};
