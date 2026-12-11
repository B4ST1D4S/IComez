<?php

use App\Domain\Catalog\ProductReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Referencia o modelo del producto en su propia columna. Los productos que ya existen la
     * toman del final de su nombre (p. ej. «Soporte 602-A» → «602-A»); el nombre no cambia.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('reference', ProductReference::MAX_LENGTH)->nullable()->after('code')->comment('Referencia o modelo (p. ej. 602-A)');
            $table->index(['organization_id', 'reference']);
        });

        DB::table('products')->whereNull('reference')->orderBy('id')->select(['id', 'name'])
            ->chunkById(500, function ($products): void {
                foreach ($products as $product) {
                    $reference = ProductReference::fromName((string) $product->name);

                    if ($reference !== null) {
                        DB::table('products')->where('id', $product->id)->update(['reference' => $reference]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'reference']);
            $table->dropColumn('reference');
        });
    }
};
