<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opción por catálogo (Treinta, ADR-010): calcular el precio desde el precio al público que
 * sugiere el proveedor («Detal»). La ganancia de cada producto queda en Detal − costo y se le
 * suma la mensajería configurada; el IVA lo aplica el motor de precios como siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_sources', function (Blueprint $table) {
            $table->boolean('use_reference_price')->default(false)->after('cost_tax_rate')->comment('Ganancia = precio detal del proveedor − costo');
            $table->bigInteger('shipping_per_unit')->nullable()->after('use_reference_price')->comment('Mensajería a sumar al precio de cada producto, en pesos');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_sources', fn (Blueprint $table) => $table->dropColumn(['use_reference_price', 'shipping_per_unit']));
    }
};
