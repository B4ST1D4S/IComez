<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Opciones de precio por producto (ADR-012): ganancia en pesos fijos como alternativa al
 * margen %, y gastos por unidad que se suman al precio (envío incluido y otros).
 * Ninguno tiene valor por defecto: vacío = no aplica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->bigInteger('margin_amount')->nullable()->after('margin_percent')->comment('Ganancia fija en pesos por unidad (si se usa, reemplaza al margen %)');
            $table->bigInteger('shipping_included')->nullable()->after('tax_rate')->comment('Envío al cliente incluido en el precio, por unidad');
            $table->bigInteger('extra_cost')->nullable()->after('shipping_included')->comment('Otros gastos por unidad');
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_pricing_options_check CHECK ((margin_amount IS NULL OR margin_amount > 0) AND (shipping_included IS NULL OR shipping_included >= 0) AND (extra_cost IS NULL OR extra_cost >= 0))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_pricing_options_check');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['margin_amount', 'shipping_included', 'extra_cost']));
    }
};
