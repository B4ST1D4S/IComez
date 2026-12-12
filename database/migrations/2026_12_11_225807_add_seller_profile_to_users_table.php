<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos que el vendedor completa al entrar por primera vez a su portal: documento,
 * celular adicional y dirección (el correo y el celular ya existen en users).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('document_type', 5)->nullable()->after('phone')->comment('CC, CE, PPT o PA');
            $table->string('document_number', 20)->nullable()->after('document_type');
            $table->string('phone_secondary', 20)->nullable()->after('document_number');
            $table->string('address', 200)->nullable()->after('phone_secondary');
            $table->timestamp('profile_completed_at')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['document_type', 'document_number', 'phone_secondary', 'address', 'profile_completed_at']);
        });
    }
};
