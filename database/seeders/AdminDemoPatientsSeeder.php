<?php

namespace Database\Seeders;

use App\Models\Clinical\Consultation;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class AdminDemoPatientsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Find Admin User
        $admin = User::where('email', 'admin@local.test')->first();

        if (! $admin) {
            $this->command->info("Admin user 'admin@local.test' not found. Falling back to User ID 1.");
            $admin = User::find(1);
        }

        if (! $admin) {
            $this->command->error('No admin user found. Aborting.');

            return;
        }

        $orgId = $admin->current_organization_id;
        if (! $orgId) {
            $this->command->warn('User has no current organization. Assigning to Org ID 1.');
            $orgId = 1;
            $admin->update(['current_organization_id' => 1]);
        }

        $this->command->info("Seeding for User: {$admin->email} (ID: {$admin->id}) - Org: {$orgId}");

        // 2. Define 5 Distinct Patient Profiles
        $profiles = [
            ['n' => 'Roberto', 'last' => 'Gomez Bolaños', 'sex' => 'M', 'age' => 45],
            ['n' => 'Florinda', 'last' => 'Meza Garcia', 'sex' => 'F', 'age' => 42],
            ['n' => 'Ruben', 'last' => 'Aguirre Fuentes', 'sex' => 'M', 'age' => 50],
            ['n' => 'Maria', 'last' => 'Antonieta Nieves', 'sex' => 'F', 'age' => 38],
            ['n' => 'Edgar', 'last' => 'Vivar Villanueva', 'sex' => 'M', 'age' => 48],
        ];

        foreach ($profiles as $p) {
            $patient = Patient::create([
                'organization_id' => $orgId,
                'created_by_user_id' => $admin->id,
                'first_name' => $p['n'],
                'paternal_last_name' => $p['last'],
                'maternal_last_name' => 'Demo', // Distinguishable
                'sex' => $p['sex'],
                'birth_date' => Carbon::now()->subYears($p['age']),
                'email' => strtolower($p['n']).'.'.rand(100, 999).'@demo.com',
                'mobile_phone' => '55'.rand(10000000, 99999999),
                'curp' => strtoupper(substr($p['last'], 0, 2).substr($p['n'], 0, 1).rand(80, 99).'0101HDFAAA'.rand(0, 9)),
                'public_id' => \Illuminate\Support\Str::uuid(),
            ]);

            $this->command->info("Created Patient: {$patient->first_name} {$patient->paternal_last_name}");

            // 3. Create Consultations with Vital Signs (History)
            // Generate 6 months of data
            for ($i = 6; $i >= 0; $i--) {
                $consultDate = Carbon::now()->subMonths($i)->subDays(rand(1, 15));

                Consultation::create([
                    'organization_id' => $orgId,
                    'patient_id' => $patient->id,
                    'doctor_id' => $admin->id,
                    'consulted_at' => $consultDate,
                    'created_at' => $consultDate,
                    'updated_at' => $consultDate,
                    'reason' => 'Consulta de Control - Demo',

                    // VITAL SIGNS
                    'weight_kg' => 70 + rand(-2, 2) + ($i * 0.5), // fluctuating weight
                    'height_cm' => 170,
                    'bmi' => 24.2, // Rough approx
                    'temperature' => 36.5 + (rand(0, 5) / 10),
                    'heart_rate' => rand(60, 85),
                    'respiratory_rate' => rand(12, 18),
                    'bp_systolic' => rand(110, 130),
                    'bp_diastolic' => rand(70, 85),
                    'oxygen_saturation' => rand(95, 99),
                    'glucose_mg_dl' => rand(85, 110),

                    'subjective' => 'Paciente refiere sentirse bien.',
                    'objective' => 'Signos vitales estables.',
                    'analysis' => 'Buen estado general.',
                    'plan' => 'Continuar con dieta y ejercicio.',
                ]);
            }
        }

        $this->command->info('Seeding Completed.');
    }
}
