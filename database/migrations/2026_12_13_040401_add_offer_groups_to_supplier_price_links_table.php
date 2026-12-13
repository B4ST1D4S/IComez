<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prioridades del enlace de precios al proveedor (D-34): mientras el enlace está vigente,
 * cada nueva solicitud se suma al mismo enlace como «Prioridad 2», «Prioridad 3»…
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_price_links', function (Blueprint $table) {
            $table->json('offer_groups')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_price_links', fn (Blueprint $table) => $table->dropColumn('offer_groups'));
    }
};
