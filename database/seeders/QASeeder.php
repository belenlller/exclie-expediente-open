<?php

namespace Database\Seeders;

use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class QASeeder extends Seeder
{
    public function run(): void
    {
        // 1. Ensure Admin User & Org
        $user = User::firstOrCreate(
            ['email' => 'admin@local.test'],
            [
                'name' => 'Admin QA',
                'password' => Hash::make('password'),
                'is_active' => true,
                'is_admin' => true,
            ]
        );

        $org = Organization::firstOrCreate(
            ['slug' => 'default'],
            ['name' => 'Default Organization', 'status' => 'active']
        );

        // Ensure user has org
        if (! $user->current_organization_id) {
            $user->current_organization_id = $org->id;
            $user->save();
        }

        // 2. Create QA Patient
        $patient = Patient::firstOrCreate(
            ['email' => 'qa_patient@exclie.test'],
            [
                'organization_id' => $org->id,
                'first_name' => 'Juan',
                'paternal_last_name' => 'Perez',
                'maternal_last_name' => 'QA',
                'birth_date' => '1990-01-01',
                'sex' => 'Masculino',
                'mobile_phone' => '5555555555',
            ]
        );

        // 3. Create Doctor
        $doctor = Doctor::firstOrCreate(
            ['email' => 'dr_qa@exclie.test'],
            [
                'organization_id' => $org->id,
                'first_name' => 'Dr. House',
                'paternal_last_name' => 'Test',
                'specialty' => 'Diagnostico',
            ]
        );

        // 4. Create FULL Consultation
        $consultation = Consultation::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'created_by_user_id' => $user->id,
            'consulted_at' => now(),
            'visit_kind' => 'Primera Vez',
            'weight_kg' => 80.5,
            'height_m' => 1.80,
            'temp' => 36.5,
            'bp_systolic' => 120,
            'bp_diastolic' => 80,
            'reason' => 'QA Test - Dolor de cabeza',
            'subjective' => 'Paciente refiere dolor desde ayer.',
            'objective' => 'Paciente alerta, orientado.',
            'assessment' => 'Cefalea tensional.',
            'plan' => 'Manejo sintomático.',
        ]);

        // 5. Add Prescriptions
        $consultation->prescriptions()->createMany([
            [
                'medication' => 'Paracetamol 500mg (QA)',
                'dosage' => '500mg',
                'frequency' => 'Cada 8 horas',
                'duration' => '3 dias',
                'notes' => 'Tomar con alimentos',
            ],
            [
                'medication' => 'Ibuprofeno 400mg (QA)',
                'dosage' => '400mg',
                'frequency' => 'Cada 12 horas',
                'duration' => 'Si persiste dolor',
            ],
        ]);

        // 6. Add Medical Order
        $consultation->orders()->create([
            'created_by_user_id' => $user->id,
            'type' => 'Laboratorio',
            'content' => 'Biometria Hematica Completa (QA)',
            'notes' => 'Ayuno de 8 horas',
        ]);

        // 7. Add Vaccine
        $consultation->vaccines()->create([
            'vaccine_name' => 'Influenza Estacional (QA)',
            'dose_type' => 'Dosis Unica',
            'application_date' => now(),
            'notes' => 'Brazo izquierdo',
        ]);

        // 8. Add Surgical Note
        $consultation->surgicalNote()->create([
            'surgeon' => 'Dr. House Test',
            'procedure_name' => 'Apendicectomía Laparoscópica (QA)',
            'description' => 'Procedimiento sin complicaciones. Hallazgos normales.',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'notes' => 'Recuperación favorable.',
        ]);

        $this->command->info("QA Consultation Created for Patient: {$patient->first_name} {$patient->paternal_last_name}");
        $this->command->info("Consultation ID: {$consultation->id}");
    }
}
