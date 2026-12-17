<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orden de la vitrina (D-53): puesto con el que un producto sale primero en la tienda
 * (1 = el primero). Vacío = sin prioridad, sigue el orden de siempre. Las palabras de la
 * última lista quedan en la organización para volver a editarlas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('store_rank')->nullable()->after('is_featured');
            $table->index(['organization_id', 'store_rank']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->json('store_priority_keywords')->nullable()->after('show_promo_bar');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'store_rank']);
            $table->dropColumn('store_rank');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('store_priority_keywords');
        });
    }
};
