<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Varios proveedores para un mismo producto (ADR-003, D-35):
 * - suppliers.priority: desempate entre proveedores con el mismo costo (1 = primero). Siempre
 *   se compra al más barato con existencias; si se agota, sigue el siguiente.
 * - products.merged_into_id: producto repetido que se unió a otro; su enlace redirige al que quedó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedSmallInteger('priority')->nullable()->comment('Desempate a igual costo: 1 primero; vacío = después de los que tienen prioridad');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->constrained('products')->nullOnDelete()
                ->comment('Producto al que se unió este repetido');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('merged_into_id'));
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('priority'));
    }
};
