<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acceso al mini módulo de guías por persona del proveedor (D-41): el encargado, quien paga
 * y el mensajero tienen cada uno su enlace y ven solo lo suyo. El enlace general del
 * proveedor (`suppliers.dispatch_token`) sigue siendo el del encargado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->string('dispatch_role', 20)->nullable()->comment('Acceso a guías: manager | payments | courier');
            $table->string('dispatch_token', 64)->nullable()->unique()->comment('Enlace personal al mini módulo de guías');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->dropColumn(['dispatch_role', 'dispatch_token']);
        });
    }
};
