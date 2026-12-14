<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Domicilio del proveedor por zona (D-38). No es otra lista de zonas: cada fila apunta a una
 * zona de «Zonas de envío» y solo guarda cuánto cobra ese proveedor por entregar allí.
 * Sin fila, la guía usa el domicilio general del proveedor (`suppliers.dispatch_fee`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_zone_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipping_zone_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fee')->comment('Domicilio que cobra el proveedor en esta zona (pesos)');
            $table->timestamps();

            $table->unique(['supplier_id', 'shipping_zone_id']);
            $table->index('organization_id');
        });

        Schema::table('supplier_dispatches', function (Blueprint $table) {
            $table->string('delivery_fee_source', 10)->default('general')->after('delivery_fee')
                ->comment('De dónde salió el domicilio: zone | general | manual');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_dispatches', function (Blueprint $table) {
            $table->dropColumn('delivery_fee_source');
        });

        Schema::dropIfExists('supplier_zone_fees');
    }
};
