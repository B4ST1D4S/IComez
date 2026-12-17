<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versiones livianas de cada foto de producto (D-54): miniatura de 600 px para tarjetas,
 * listas y el panel, y foto grande de 1400 px para la ficha. La original no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->string('thumb_path')->nullable()->after('path');
            $table->string('large_path')->nullable()->after('thumb_path');
            $table->timestamp('variants_generated_at')->nullable()->after('large_path');
            $table->index('variants_generated_at');
        });
    }

    public function down(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->dropIndex(['variants_generated_at']);
            $table->dropColumn(['thumb_path', 'large_path', 'variants_generated_at']);
        });
    }
};
