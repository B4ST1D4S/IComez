<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos extra que publican algunos catálogos (Treinta, ADR-010): precio al público sugerido por
 * el proveedor («Detal»), stock y descripción. Se guardan en la lista del catálogo para que
 * lleguen al producto al importarlo desde «Sin categoría», y el precio sugerido queda en la
 * oferta para mostrarlo al equipo (nunca al cliente, ni se usa como precio sin decisión).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_source_items', function (Blueprint $table) {
            $table->integer('reported_quantity')->nullable()->after('pack_info')->comment('Stock que publica el proveedor');
            $table->bigInteger('reference_price')->nullable()->after('reported_quantity')->comment('Precio al público sugerido por el proveedor');
            $table->text('description')->nullable()->after('reference_price');
        });

        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->bigInteger('reference_price')->nullable()->after('cost')->comment('Precio al público sugerido por el proveedor (referencia interna)');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_offers', fn (Blueprint $table) => $table->dropColumn('reference_price'));
        Schema::table('catalog_source_items', fn (Blueprint $table) => $table->dropColumn(['reported_quantity', 'reference_price', 'description']));
    }
};
