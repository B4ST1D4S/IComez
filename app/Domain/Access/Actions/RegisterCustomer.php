<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\AccessRuleException;
use App\Domain\Bonuses\CustomerBonuses;
use App\Models\Customer;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Registro público de clientes (ADR-011). Siempre crea el rol «cliente»: nadie elige su rol.
 * Si el celular ya existe como cliente sin cuenta, se vincula, pero sus pedidos anteriores
 * NO se muestran en «Mi cuenta» (solo los hechos con sesión), para proteger esos datos.
 */
class RegisterCustomer
{
    /**
     * @param  string  $phone  57 + 10 dígitos.
     */
    public function handle(string $name, string $email, string $phone, string $password, bool $acceptsMarketing): User
    {
        $organization = app(CurrentOrganization::class)->getOrFail();
        $email = mb_strtolower(trim($email));

        if (User::query()->where('email', $email)->exists()) {
            throw new AccessRuleException('Ya existe una cuenta con ese correo. Ingresa o recupera tu contraseña.');
        }

        return DB::transaction(function () use ($organization, $name, $email, $phone, $password, $acceptsMarketing): User {
            $customer = Customer::query()->where('phone', $phone)->lockForUpdate()->first();

            if ($customer !== null && User::query()->where('customer_id', $customer->id)->exists()) {
                throw new AccessRuleException('Ese celular ya tiene una cuenta. Ingresa con tu correo o recupera tu contraseña.');
            }

            $consent = ['data_consent_at' => now(), 'data_consent_version' => config('icomez.privacy_policy_version')];

            if ($customer === null) {
                $customer = Customer::query()->create(['name' => trim($name), 'phone' => $phone, 'email' => $email] + $consent);
            } else {
                $customer->forceFill(['email' => $customer->email ?? $email] + $consent)->save();
            }

            $customer->forceFill(['marketing_consent_at' => $acceptsMarketing ? now() : null])->save();

            $user = new User(['name' => trim($name), 'email' => $email, 'phone' => $phone, 'password' => $password, 'is_active' => true]);
            $user->forceFill(['organization_id' => $organization->id, 'customer_id' => $customer->id])->save();
            $user->assignRole('customer');

            // Bono de bienvenida, si el administrador lo configuró (D-55).
            app(CustomerBonuses::class)->grantWelcome($customer, $organization);

            return $user;
        });
    }
}
