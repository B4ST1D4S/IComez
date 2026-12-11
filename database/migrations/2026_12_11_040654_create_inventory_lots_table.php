<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lotes del stock propio (base para el inventario, sin pantallas todavía). Cada entrada de
     * mercancía de una variante puede traer su lote, con fechas y costo propios; los movimientos
     * de inventario dirán de qué lote salen o entran.
     */
    public function up(): void
    {
        Schema::create('inventory_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 60)->comment('Número de lote del fabricante o del proveedor');
            $table->date('received_on')->nullable()->comment('Fecha de entrada a bodega');
            $table->date('manufactured_on')->nullable();
            $table->date('expires_on')->nullable()->comment('Vencimiento (productos que vencen)');
            $table->unsignedInteger('quantity_received')->default(0);
            $table->unsignedInteger('quantity_available')->default(0);
            $table->unsignedBigInteger('unit_cost')->nullable()->comment('Costo por unidad del lote, en pesos');
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'product_variant_id', 'code']);
            $table->index(['product_variant_id', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_lots');
    }
};
