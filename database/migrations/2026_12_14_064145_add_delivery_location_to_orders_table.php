<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ubicación de entrega que el cliente comparte al pedir (D-37, opcional): refuerza la
 * dirección escrita para el mensajero propio, el del proveedor o la transportadora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('delivery_lat', 9, 6)->nullable()->comment('Ubicación de entrega compartida por el cliente');
            $table->decimal('delivery_lng', 9, 6)->nullable();
            $table->unsignedInteger('delivery_location_accuracy')->nullable()->comment('Margen del GPS en metros');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_lat', 'delivery_lng', 'delivery_location_accuracy']);
        });
    }
};
