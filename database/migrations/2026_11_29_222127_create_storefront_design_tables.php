<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Diseño de la tienda (ADR-015): paleta de colores por organización (con las que puede
 * elegir el cliente registrado), preferencia de tema de cada usuario y secciones
 * configurables del inicio (banners, promociones, novedades, tendencia…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('store_palette', 30)->default('nova')->comment('Paleta del tema claro de la tienda');
            $table->json('allowed_palettes')->nullable()->comment('Paletas que puede elegir el cliente registrado; vacío = no elige');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('store_palette', 30)->nullable()->comment('Paleta elegida por el usuario en la tienda');
            $table->string('theme_mode', 10)->nullable()->comment('light | dark | system');
        });

        Schema::create('store_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('eyebrow', 60)->nullable()->comment('Rótulo pequeño sobre el título');
            $table->string('title', 120)->nullable();
            $table->string('subtitle', 300)->nullable();
            $table->string('button_label', 40)->nullable();
            $table->string('button_url')->nullable();
            $table->string('image_path')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->json('product_ids')->nullable()->comment('Productos elegidos a mano, en orden');
            $table->unsignedTinyInteger('item_limit')->default(8);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_sections');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['store_palette', 'theme_mode']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn(['store_palette', 'allowed_palettes']));
    }
};
