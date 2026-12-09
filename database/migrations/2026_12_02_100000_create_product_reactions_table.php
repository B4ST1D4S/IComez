<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Descubre» y botones sociales (ADR-020): me gusta y guardados por producto.
 *
 * El dueño de la reacción es el cliente con cuenta («u:{id}») o, si no inició sesión, un
 * identificador anónimo del dispositivo («d:{token}», cookie aleatoria sin datos personales).
 * Al iniciar sesión, lo del dispositivo pasa a la cuenta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->comment('like | save');
            $table->string('owner_key', 60)->comment('u:{user_id} o d:{token del dispositivo}');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['product_id', 'kind', 'owner_key']);
            $table->index(['owner_key', 'kind']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->jsonb('social_settings')->nullable()->comment('Botones sociales y «Descubre» (ADR-020)');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('social_settings'));
        Schema::dropIfExists('product_reactions');
    }
};
