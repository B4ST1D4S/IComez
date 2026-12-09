<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

/**
 * Crea el primer superadministrador. Si no se pasa --password, la pide de forma
 * oculta; con --generate genera una contraseña segura y la muestra una sola vez.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'icomez:create-admin {email} {name} {--generate : Generar una contraseña aleatoria}';

    protected $description = 'Crea un usuario superadministrador de IComez';

    public function handle(): int
    {
        $organization = Organization::query()->where('slug', config('icomez.storefront_organization'))->first();

        if ($organization === null) {
            $this->error('Primero ejecuta: php artisan db:seed');

            return self::FAILURE;
        }

        $plain = $this->option('generate')
            ? Str::password(20)
            : password(label: 'Contraseña', required: true);

        $validator = Validator::make(
            ['email' => $this->argument('email'), 'password' => $plain],
            ['email' => ['required', 'email', 'unique:users,email'], 'password' => [Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'organization_id' => $organization->id,
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'password' => $plain,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole(Permissions::SUPER_ADMIN);

        $this->info("Superadministrador creado: {$user->email}");

        if ($this->option('generate')) {
            $this->warn("Contraseña (se muestra una sola vez): {$plain}");
        }

        $this->line('Al entrar a /admin se te pedirá configurar la autenticación en dos pasos.');

        return self::SUCCESS;
    }
}
