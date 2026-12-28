<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\RoleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CreateAdminUser extends Command
{
    protected $signature = 'user:create-admin';

    protected $description = 'Crea un usuario con el rol admin';

    public function handle(RoleService $roles): int
    {
        if (! Role::where('name', 'admin')->exists()) {
            $this->error('Falta el rol admin. Ejecuta: php artisan db:seed --class=RolesAndPermissionsSeeder');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->ask('Nombre'),
            'email' => Str::lower((string) $this->ask('Email')),
            'password' => $this->secret('Contraseña'),
            'password_confirmation' => $this->secret('Repite la contraseña'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'max:255', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($data, $roles): void {
            $roles->sync(User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]), ['admin']);
        });

        $this->info('Administrador creado.');

        return self::SUCCESS;
    }
}
