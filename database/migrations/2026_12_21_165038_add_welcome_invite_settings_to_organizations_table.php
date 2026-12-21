<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso «Regístrate y gana» configurable (D-56): se puede apagar y elegir cada cuántas horas
 * vuelve a salir a quien lo cerró.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('welcome_invite_enabled')->default(true);
            $table->unsignedSmallInteger('welcome_invite_hours')->default(6);
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['welcome_invite_enabled', 'welcome_invite_hours']);
        });
    }
};
