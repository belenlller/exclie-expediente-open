<?php

namespace Database\Seeders;

use App\Models\AppointmentType;
use App\Models\User;
use Illuminate\Database\Seeder;

class DefaultAppointmentTypesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get all users to create default appointment types for each
        $users = User::all();

        foreach ($users as $user) {
            // Check if user already has appointment types
            if (AppointmentType::where('user_id', $user->id)->exists()) {
                continue;
            }

            // Create default appointment types
            AppointmentType::create([
                'user_id' => $user->id,
                'name' => 'Consulta de primera vez',
                'color' => '#17a2b8', // Cyan/Turquoise
                'duration' => 30,
                'order' => 1,
            ]);

            AppointmentType::create([
                'user_id' => $user->id,
                'name' => 'Consulta subsecuente',
                'color' => '#fd7e14', // Orange
                'duration' => 20,
                'order' => 2,
            ]);
        }

        $this->command->info('Default appointment types created for all users.');
    }
}
