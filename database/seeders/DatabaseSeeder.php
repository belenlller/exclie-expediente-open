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
        $this->call([
            MxStatesSeeder::class,
            RolesAndPermissionsSeeder::class, // Crear roles y permisos primero
            AdminUserSeeder::class,
            DemoClinicalSeeder::class,
            SpecialtiesSeeder::class,
            ObservationTypesSeeder::class,
            QuestionnaireDemoInstrumentSeeder::class,
        ]);
    }
}
