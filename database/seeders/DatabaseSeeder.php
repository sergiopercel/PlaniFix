<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Datos de referencia de la aplicación (antes que el admin, que puede fallar si falta su configuración).
        $this->call(CategoriaSeeder::class);

        $admin = config('planifix.admin');

        if (empty($admin['email']) || empty($admin['password'])) {
            throw new RuntimeException('Define ADMIN_EMAIL y ADMIN_PASSWORD en el archivo .env antes de ejecutar el seeder.');
        }

        // firstOrCreate: si el admin ya existe no se toca (no se sobrescribe su contraseña).
        // La contraseña se cifra sola por el cast 'hashed' del modelo User.
        User::firstOrCreate(
            ['email' => $admin['email']],
            [
                'name' => $admin['name'],
                'password' => $admin['password'],
                'rol' => 'admin',
            ]
        );
    }
}
