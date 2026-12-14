<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Visitas por entrada a la tienda (ADR-017): cada vez que alguien entra cuenta como una visita.
 * Una entrada termina tras 30 minutos sin actividad; si vuelve más tarde, es otra visita.
 * Igual que store_visits, no guarda IP, sesión ni datos personales.
 * El historial se arma con store_visits: una entrada por visitante y día.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->date('visited_on');
            $table->string('visitor_hash', 32)->comment('Huella anónima del día; no identifica a la persona');
            $table->string('landing_path', 191)->comment('Página por la que entró');
            $table->unsignedInteger('pages')->default(1)->comment('Páginas vistas en esta visita');
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 60)->nullable()->comment('utm_source o dominio de origen');
            $table->boolean('is_mobile')->default(false);
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');

            $table->index(['organization_id', 'visited_on']);
            $table->index(['seller_id', 'visited_on']);
        });

        DB::statement(<<<'SQL'
            INSERT INTO store_entries (organization_id, visited_on, visitor_hash, landing_path, pages, seller_id, source, is_mobile, started_at, last_seen_at)
            SELECT organization_id, visited_on, visitor_hash,
                   (array_agg(path ORDER BY created_at, id))[1],
                   count(*),
                   max(seller_id),
                   (array_agg(source ORDER BY created_at, id))[1],
                   bool_or(is_mobile),
                   min(created_at),
                   max(created_at)
            FROM store_visits
            GROUP BY organization_id, visited_on, visitor_hash
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('store_entries');
    }
};
