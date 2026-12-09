<?php

use App\Domain\Codes\SupplierShortCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Abreviatura visible del proveedor (VTC_01): se muestra como marca de agua en las tarjetas de
 * la tienda, en el detalle del pedido y en el portal del mensajero. Los proveedores existentes
 * reciben la suya al migrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('short_code', 12)->nullable()->after('code')->comment('Abreviatura visible, ej. VTC_01');
        });

        DB::table('suppliers')->orderBy('id')->get(['id', 'organization_id', 'name'])->each(function (object $supplier): void {
            DB::table('suppliers')->where('id', $supplier->id)->update([
                'short_code' => SupplierShortCode::next((int) $supplier->organization_id, (string) $supplier->name, (int) $supplier->id),
            ]);
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->unique(['organization_id', 'short_code']);
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'short_code']);
            $table->dropColumn('short_code');
        });
    }
};
