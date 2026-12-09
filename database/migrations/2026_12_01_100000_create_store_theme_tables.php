<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temas visuales de la tienda (ADR-019): el tema publicado de la organización y el
 * historial de versiones (borradores, publicaciones y restauraciones). Reversible: al
 * revertir, la tienda vuelve al diseño original sin perder nada más.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('store_theme', 30)->default('original')->comment('Tema visual publicado de la tienda');
        });

        Schema::create('store_theme_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('theme', 30)->comment('Tema visual (StoreTheme)');
            $table->string('theme_version', 10)->comment('Versión del diseño del tema al guardarlo');
            $table->string('status', 20)->default('draft')->comment('draft | published | superseded | discarded');
            $table->jsonb('settings')->nullable()->comment('Ajustes del tema (para futuras personalizaciones)');
            $table->string('note', 250)->nullable();
            $table->foreignId('restored_from_id')->nullable()->constrained('store_theme_versions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_theme_versions');
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('store_theme'));
    }
};
