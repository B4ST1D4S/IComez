<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enlace de precios con una lista elegida de productos: el proveedor solo ve esos
 * (null = todos sus productos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_price_links', function (Blueprint $table) {
            $table->jsonb('offer_ids')->nullable()->after('token');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_price_links', function (Blueprint $table) {
            $table->dropColumn('offer_ids');
        });
    }
};
