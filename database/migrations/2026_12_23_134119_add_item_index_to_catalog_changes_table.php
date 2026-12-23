<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índice para buscar las novedades de cada producto del proveedor (tarjetas de la
 * sincronización, D-62): por catálogo y referencia, la última pendiente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_changes', function (Blueprint $table) {
            $table->index(['catalog_source_id', 'external_id', 'id'], 'catalog_changes_item_index');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_changes', function (Blueprint $table) {
            $table->dropIndex('catalog_changes_item_index');
        });
    }
};
