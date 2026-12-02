<?php

namespace Database\Seeders;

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
        $this->call(EjercicioSeeder::class);

        // La cuenta demo solo existe si está activa (config/gogym.php).
        if (config('gogym.demo.activa')) {
            $this->call(DemoSeeder::class);
        }
    }
}
