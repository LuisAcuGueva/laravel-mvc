<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        // Datos de prueba: un administrador con contraseña conocida nunca debe llegar a producción.
        if (app()->isProduction()) {
            $this->command?->warn('Producción: no se crean usuarios ni clientes de prueba.');

            return;
        }

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ])->assignRole('admin');

        $this->call(ClientSeeder::class);
    }
}
