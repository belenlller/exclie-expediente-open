<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class AdminDemoAppointmentsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Find Admin User
        $admin = User::where('email', 'admin@local.test')->first() ?? User::find(1);
        if (! $admin) {
            $this->command->error('Admin user not found.');

            return;
        }

        // 2. Find the Demo Patients (created by AdminDemoPatientsSeeder)
        // We look for patients created by this user recently or by specific names
        $demoNames = ['Roberto', 'Florinda', 'Ruben', 'Maria', 'Edgar'];

        $patients = Patient::where('created_by_user_id', $admin->id)
            ->whereIn('first_name', $demoNames)
            ->get();

        if ($patients->isEmpty()) {
            $this->command->warn('No demo patients found. Running AdminDemoPatientsSeeder first might be needed.');
        }

        $startTime = Carbon::today()->setHour(9); // Start at 9:00 AM today

        foreach ($patients as $index => $patient) {
            // Check if appointment already exists for today
            $exists = Appointment::where('patient_id', $patient->id)
                ->whereDate('start', Carbon::today())
                ->exists();

            if (! $exists) {
                Appointment::create([
                    'user_id' => $admin->id,
                    'patient_id' => $patient->id,
                    'patient_name' => $patient->first_name.' '.$patient->paternal_last_name,
                    'title' => 'Consulta Inicial',
                    'start' => $startTime->copy(),
                    'end' => $startTime->copy()->addMinutes(30),
                    'status' => Appointment::STATUS_SCHEDULED,
                    'notes' => 'Paciente demo generado automáticamente.',
                    'color' => '#3b82f6', // Blue
                ]);

                $this->command->info("Scheduled appointment for {$patient->first_name} at ".$startTime->format('H:i'));
            } else {
                $this->command->info("Appointment already exists for {$patient->first_name} today.");
            }

            $startTime->addHour();
        }

        $this->command->info('Appointments Seeding Completed.');
    }
}
