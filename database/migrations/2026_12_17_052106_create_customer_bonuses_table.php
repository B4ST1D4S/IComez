<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bonos de descuento para clientes con cuenta (D-55): valor fijo en pesos, compra mínima y
 * vencimiento opcionales. Se usan al pedir en la tienda con sesión iniciada. Incluye el bono
 * de bienvenida configurable y el permiso «bonuses.manage» (Administrador).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount')->comment('Descuento en pesos');
            $table->bigInteger('min_purchase')->nullable()->comment('Compra mínima en productos para usarlo');
            $table->timestamp('expires_at')->nullable();
            $table->string('reason', 120)->nullable();
            $table->string('status', 20)->default('available');
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
            $table->index(['customer_id', 'status']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->bigInteger('welcome_bonus_amount')->nullable()->comment('Bono de bienvenida al registrarse (0 o vacío = sin bono)');
            $table->bigInteger('welcome_bonus_min_purchase')->nullable();
            $table->unsignedSmallInteger('welcome_bonus_days')->nullable()->comment('Días de vigencia del bono de bienvenida');
        });

        // Permiso nuevo para el Administrador (el Super administrador tiene todo).
        if (Schema::hasTable('permissions')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $permission = Permission::findOrCreate('bonuses.manage', 'web');
            Role::query()->where('name', 'admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_bonuses');

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['welcome_bonus_amount', 'welcome_bonus_min_purchase', 'welcome_bonus_days']);
        });

        Permission::query()->where('name', 'bonuses.manage')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
