<?php

namespace Database\Seeders;

use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosisCie11;
use App\Models\ConsultationDiagnosisCustom;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\PresentIllness;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DemoClinicalSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::query()->where('slug', 'default')->first();
        $admin = User::query()->where('email', 'admin@local.test')->first();

        if (! $org || ! $admin) {
            return;
        }

        // 3 doctors
        $doctors = Doctor::factory()
            ->count(3)
            ->create([
                'organization_id' => $org->id,
            ]);

        // Link first doctor to admin user for convenience.
        $doctors->first()?->forceFill(['user_id' => $admin->id])->save();

        // 30 patients
        $patients = Patient::factory()
            ->count(30)
            ->create([
                'organization_id' => $org->id,
                'created_by_user_id' => $admin->id,
            ]);

        foreach ($patients as $patient) {
            // 1–4 antecedents
            PatientAntecedent::factory()
                ->count(random_int(1, 4))
                ->create([
                    'organization_id' => $org->id,
                    'patient_id' => $patient->id,
                    'created_by_user_id' => $admin->id,
                ]);

            // 1–3 consultations over last 90 days
            $consultCount = random_int(1, 3);
            for ($i = 0; $i < $consultCount; $i++) {
                $consultedAt = Carbon::now()
                    ->subDays(random_int(0, 90))
                    ->setTime(random_int(8, 19), random_int(0, 59));

                $doctor = $doctors->random();

                $consultation = Consultation::factory()->create([
                    'organization_id' => $org->id,
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'created_by_user_id' => $admin->id,
                    'consulted_at' => $consultedAt,
                ]);

                // 1 present illness
                PresentIllness::factory()->create([
                    'consultation_id' => $consultation->id,
                ]);

                // 0–3 results
                ClinicalResult::factory()
                    ->count(random_int(0, 3))
                    ->create([
                        'organization_id' => $org->id,
                        'patient_id' => $patient->id,
                        'consultation_id' => $consultation->id,
                        'created_by_user_id' => $admin->id,
                    ]);

                // 0–2 cie11 diagnoses
                $cie11Pool = [
                    ['code' => 'BA00', 'title' => 'Common cold'],
                    ['code' => '1A00', 'title' => 'Cholera'],
                    ['code' => 'CA40.0', 'title' => 'Type 2 diabetes mellitus'],
                    ['code' => 'ME84', 'title' => 'Essential (primary) hypertension'],
                    ['code' => 'MG30', 'title' => 'Acute pharyngitis'],
                ];

                $cie11Count = random_int(0, 2);
                if ($cie11Count > 0) {
                    shuffle($cie11Pool);
                    $picked = array_slice($cie11Pool, 0, $cie11Count);

                    foreach ($picked as $idx => $item) {
                        ConsultationDiagnosisCie11::create([
                            'organization_id' => $org->id,
                            'consultation_id' => $consultation->id,
                            'cie11_code' => $item['code'],
                            'cie11_title' => $item['title'],
                            'is_primary' => $idx === 0,
                            'notes' => null,
                        ]);
                    }
                }

                // 0–1 custom diagnosis
                if (random_int(0, 1) === 1) {
                    ConsultationDiagnosisCustom::factory()->create([
                        'organization_id' => $org->id,
                        'consultation_id' => $consultation->id,
                    ]);
                }
            }
        }
    }
}
