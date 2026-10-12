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
        // Crear Administrador de prueba
        User::create([
            'name' => 'Administrador',
            'email' => 'admin@planifix.com',
            'password' => bcrypt('password'),
            'rol' => 'admin',
        ]);

        // Crear Entrenador de prueba
        User::create([
            'name' => 'Entrenador Test',
            'email' => 'entrenador@planifix.com',
            'password' => bcrypt('password'),
            'rol' => 'entrenador',
        ]);
    }
}
