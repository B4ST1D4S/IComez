<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sincronización rápida de Treinta (ADR-010): huella de lo que muestra la lista de productos
 * (precios, existencia, visible, nombre, foto). Si no cambió, no se vuelve a abrir la ficha.
 * Una vez al día se leen todas las fichas (last_full_read_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_source_items', function (Blueprint $table) {
            $table->string('fingerprint', 40)->nullable()->comment('Huella de la lista del proveedor; igual = sin cambios');
        });

        Schema::table('catalog_sources', function (Blueprint $table) {
            $table->timestamp('last_full_read_at')->nullable()->comment('Última lectura de todas las fichas');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_source_items', fn (Blueprint $table) => $table->dropColumn('fingerprint'));
        Schema::table('catalog_sources', fn (Blueprint $table) => $table->dropColumn('last_full_read_at'));
    }
};
