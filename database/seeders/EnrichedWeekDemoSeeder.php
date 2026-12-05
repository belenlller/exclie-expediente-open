<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class EnrichedWeekDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Generates a full week of appointments with COMPLETE patient medical history:
     * - 5 patients per day (35 total)
     * - Each patient has 4-6 previous consultations
     * - Each patient has 2-5 antecedents (medical history)
     * - Realistic progression of vital signs over time
     */
    public function run(): void
    {
        $this->command->info('🏥 Starting EnrichedWeekDemoSeeder...');
        $this->command->info('📋 This will create patients with COMPLETE medical history');
        $this->command->newLine();

        // Get or create necessary data
        $organization = Organization::first();
        if (! $organization) {
            $this->command->error('❌ No organization found. Please run migrations and create an organization first.');

            return;
        }

        $user = User::first();
        if (! $user) {
            $this->command->error('❌ No user found. Please create a user first.');

            return;
        }

        // Get or create a doctor
        $doctor = Doctor::first();
        if (! $doctor) {
            $this->command->info('Creating a demo doctor...');
            $doctor = Doctor::factory()->create([
                'organization_id' => $organization->id,
                'user_id' => $user->id,
            ]);
        }

        $this->command->info('📅 Generating appointments for the week...');
        $this->command->info("Organization: {$organization->name}");
        $this->command->info("Doctor: {$doctor->first_name} {$doctor->paternal_last_name}");
        $this->command->newLine();

        // Define the week range: 3 days ago to 4 days ahead (7 days total)
        $startDate = Carbon::now()->subDays(3)->startOfDay();
        $endDate = Carbon::now()->addDays(4)->endOfDay();

        $today = Carbon::now()->startOfDay();
        $totalAppointments = 0;
        $totalPatients = 0;
        $totalConsultations = 0;
        $totalAntecedents = 0;

        // Iterate through each day
        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dayName = $date->locale('es')->isoFormat('dddd D [de] MMMM');
            $this->command->info("📆 {$dayName}");

            // Generate 5 appointments per day at different times
            $appointmentTimes = [
                ['hour' => 10, 'minute' => 0],
                ['hour' => 11, 'minute' => 30],
                ['hour' => 13, 'minute' => 0],
                ['hour' => 15, 'minute' => 0],
                ['hour' => 16, 'minute' => 30],
            ];

            foreach ($appointmentTimes as $time) {
                // Create appointment datetime
                $appointmentStart = $date->copy()->setTime($time['hour'], $time['minute'], 0);
                $appointmentEnd = $appointmentStart->copy()->addHour();

                // Create a new patient for each appointment
                $patient = Patient::factory()->create([
                    'organization_id' => $organization->id,
                    'created_by_user_id' => $user->id,
                ]);
                $totalPatients++;

                $patientFullName = trim("{$patient->first_name} {$patient->paternal_last_name} {$patient->maternal_last_name}");

                // ========================================
                // CREATE PATIENT MEDICAL HISTORY
                // ========================================

                // 1. Create Antecedents (2-5 per patient)
                $numAntecedents = rand(2, 5);
                for ($i = 0; $i < $numAntecedents; $i++) {
                    PatientAntecedent::factory()->create([
                        'organization_id' => $organization->id,
                        'patient_id' => $patient->id,
                        'created_by_user_id' => $user->id,
                    ]);
                    $totalAntecedents++;
                }

                // Add gynecological antecedent for female patients
                if ($patient->sex === 'F' && rand(1, 100) > 30) {
                    PatientAntecedent::factory()->gynecological()->create([
                        'organization_id' => $organization->id,
                        'patient_id' => $patient->id,
                        'created_by_user_id' => $user->id,
                    ]);
                    $totalAntecedents++;
                }

                // 2. Create Previous Consultations (4-6 per patient)
                $numPreviousConsultations = rand(4, 6);
                $baseWeight = rand(50, 95);
                $baseBpSystolic = rand(110, 140);

                for ($i = 0; $i < $numPreviousConsultations; $i++) {
                    // Create consultations going back in time (oldest first)
                    $consultDate = Carbon::now()
                        ->subMonths($numPreviousConsultations - $i)
                        ->subDays(rand(0, 28))
                        ->setTime(rand(9, 17), rand(0, 1) * 30, 0);

                    // Simulate realistic progression of vital signs
                    $weightVariation = rand(-3, 3);
                    $bpVariation = rand(-10, 10);

                    Consultation::factory()->create([
                        'organization_id' => $organization->id,
                        'patient_id' => $patient->id,
                        'doctor_id' => $doctor->id,
                        'consulted_at' => $consultDate,
                        'visit_kind' => $i === 0 ? 'PRIMERA_VEZ' : 'SUBSECUENTE',
                        'weight_kg' => $baseWeight + $weightVariation,
                        'bp_systolic' => $baseBpSystolic + $bpVariation,
                        'created_by_user_id' => $user->id,
                    ]);
                    $totalConsultations++;
                }

                // ========================================
                // CREATE CURRENT APPOINTMENT
                // ========================================

                // Determine appointment status based on date
                $isPast = $appointmentStart->lt($today);
                $isToday = $appointmentStart->isSameDay($today);
                $isFuture = $appointmentStart->gt($today->copy()->endOfDay());

                $consultation = null;

                if ($isPast) {
                    // Past appointments: finished with consultation
                    $appointment = Appointment::factory()
                        ->finished()
                        ->create([
                            'user_id' => $user->id,
                            'patient_id' => $patient->id,
                            'patient_name' => $patientFullName,
                            'start' => $appointmentStart,
                            'end' => $appointmentEnd,
                        ]);

                    // Create consultation for finished appointment
                    $consultation = Consultation::factory()->create([
                        'organization_id' => $organization->id,
                        'patient_id' => $patient->id,
                        'doctor_id' => $doctor->id,
                        'consulted_at' => $appointmentStart,
                        'visit_kind' => 'SUBSECUENTE',
                        'created_by_user_id' => $user->id,
                    ]);
                    $totalConsultations++;

                    // Link consultation to appointment
                    $appointment->update(['consultation_id' => $consultation->id]);

                    $this->command->line("  ✅ {$appointmentStart->format('H:i')} - {$patientFullName} ({$numPreviousConsultations} consultas previas, {$numAntecedents} antecedentes)");

                } elseif ($isToday) {
                    // Today: mix of finished and scheduled
                    $isFinished = $appointmentStart->lt(Carbon::now());

                    if ($isFinished) {
                        $appointment = Appointment::factory()
                            ->finished()
                            ->create([
                                'user_id' => $user->id,
                                'patient_id' => $patient->id,
                                'patient_name' => $patientFullName,
                                'start' => $appointmentStart,
                                'end' => $appointmentEnd,
                            ]);

                        $consultation = Consultation::factory()->create([
                            'organization_id' => $organization->id,
                            'patient_id' => $patient->id,
                            'doctor_id' => $doctor->id,
                            'consulted_at' => $appointmentStart,
                            'visit_kind' => 'SUBSECUENTE',
                            'created_by_user_id' => $user->id,
                        ]);
                        $totalConsultations++;

                        $appointment->update(['consultation_id' => $consultation->id]);
                        $this->command->line("  ✅ {$appointmentStart->format('H:i')} - {$patientFullName} ({$numPreviousConsultations} consultas previas)");
                    } else {
                        $appointment = Appointment::factory()->create([
                            'user_id' => $user->id,
                            'patient_id' => $patient->id,
                            'patient_name' => $patientFullName,
                            'start' => $appointmentStart,
                            'end' => $appointmentEnd,
                            'status' => Appointment::STATUS_SCHEDULED,
                            'color' => '#3B82F6',
                        ]);
                        $this->command->line("  📅 {$appointmentStart->format('H:i')} - {$patientFullName} ({$numPreviousConsultations} consultas previas)");
                    }

                } else {
                    // Future appointments: scheduled only
                    $appointment = Appointment::factory()->create([
                        'user_id' => $user->id,
                        'patient_id' => $patient->id,
                        'patient_name' => $patientFullName,
                        'start' => $appointmentStart,
                        'end' => $appointmentEnd,
                        'status' => Appointment::STATUS_SCHEDULED,
                        'color' => '#3B82F6',
                    ]);
                    $this->command->line("  📅 {$appointmentStart->format('H:i')} - {$patientFullName} ({$numPreviousConsultations} consultas previas)");
                }

                $totalAppointments++;
            }

            $this->command->newLine();
        }

        $this->command->newLine();
        $this->command->info('✨ EnrichedWeekDemoSeeder completed successfully!');
        $this->command->info('📊 Summary:');
        $this->command->info("   • Total Patients Created: {$totalPatients}");
        $this->command->info("   • Total Appointments: {$totalAppointments}");
        $this->command->info("   • Total Consultations: {$totalConsultations}");
        $this->command->info("   • Total Antecedents: {$totalAntecedents}");
        $this->command->info('   • Average Consultations per Patient: '.round($totalConsultations / $totalPatients, 1));
        $this->command->info('   • Average Antecedents per Patient: '.round($totalAntecedents / $totalPatients, 1));
        $this->command->info("   • Date Range: {$startDate->format('Y-m-d')} to {$endDate->format('Y-m-d')}");
        $this->command->newLine();
        $this->command->info('🎯 Next steps:');
        $this->command->info('   1. Visit the Agenda to see the full week schedule');
        $this->command->info("   2. Check 'Pacientes' section - each has 4-6 consultations");
        $this->command->info('   3. Review patient antecedents (allergies, chronic diseases)');
        $this->command->info('   4. Test search and filters with rich medical history');
    }
}
