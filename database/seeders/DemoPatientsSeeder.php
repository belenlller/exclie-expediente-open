<?php

namespace Database\Seeders;

use App\Models\Consultation;
use App\Models\ConsultationDiagnosisCie11;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoPatientsSeeder extends Seeder
{
    public function run()
    {
        $faker = Faker::create('es_MX');

        // 1. Get Context (Organization and Doctor)
        $organization = Organization::first();
        if (! $organization) {
            $this->command->error('No organization found. Please seed organizations first.');

            return;
        }

        $doctorUser = User::role('Medico')->first() ?? User::first();

        $this->command->info("Seeding data for Organization: {$organization->name} with Doctor: {$doctorUser->name}");

        // Common disease patterns for realistic data
        $scenarios = [
            [
                'condition' => 'Diabetes Tipo 2',
                'diagnoses' => [
                    ['code' => '5A10', 'title' => 'Diabetes mellitus tipo 2'],
                    ['code' => 'GB54', 'title' => 'Vitamina D deficiencia'],
                    ['code' => 'BA00', 'title' => 'Hipertensión esencial'],
                ],
                'meds' => ['Metformina 850mg', 'Glibenclamida 5mg', 'Losartán 50mg'],
                'labs' => ['Hemoglobina Glicosilada', 'Química Sanguínea 24', 'Examen General de Orina'],
            ],
            [
                'condition' => 'Hipertensión',
                'diagnoses' => [
                    ['code' => 'BA00', 'title' => 'Hipertensión esencial'],
                    ['code' => 'XT9T', 'title' => 'Obesidad grado I'],
                    ['code' => 'CA23', 'title' => 'Rinitis alérgica'],
                ],
                'meds' => ['Telmisartán 40mg', 'Hidroclorotiazida 12.5mg', 'Loratadina 10mg'],
                'labs' => ['Perfil de Lípidos', 'Electrocardiograma', 'Tele de Tórax'],
            ],
            [
                'condition' => 'Infección Respiratoria',
                'diagnoses' => [
                    ['code' => 'CA40', 'title' => 'Neumonía adquirida en la comunidad'],
                    ['code' => 'MD10', 'title' => 'Fiebre de origen desconocido'],
                    ['code' => 'RA01', 'title' => 'Tos crónica'],
                ],
                'meds' => ['Amoxicilina/Clavulánico 875/125mg', 'Paracetamol 500mg', 'Ambroxol 30mg'],
                'labs' => ['Biometría Hemática', 'Prueba Influenza/COVID', 'Radiografía de Tórax'],
            ],
            [
                'condition' => 'Control Prenatal',
                'diagnoses' => [
                    ['code' => 'JA00', 'title' => 'Embarazo, parto o puerperio'],
                    ['code' => 'GB01', 'title' => 'Anemia por deficiencia de hierro'],
                    ['code' => 'QA40', 'title' => 'Control de embarazo normal'],
                ],
                'meds' => ['Ácido Fólico 4mg', 'Fumarato Ferroso 200mg', 'Multivitamínico prenatal'],
                'labs' => ['Grupo y Rh', 'General de Orina', 'Ultrasonido Obstétrico'],
            ],
            [
                'condition' => 'Gastroenteritis',
                'diagnoses' => [
                    ['code' => '1A00', 'title' => 'Gastroenteritis bacteriana'],
                    ['code' => 'ME10', 'title' => 'Dolor abdominal'],
                    ['code' => 'DA94', 'title' => 'Diarrea y gastroenteritis de presunto origen infeccioso'],
                ],
                'meds' => ['Ciprofloxacino 500mg', 'Loperamida 2mg', 'Suero Oral'],
                'labs' => ['Coprocultivo', 'Reacciones Febriles', 'Electrolitos Séricos'],
            ],
        ];

        // 2. Create 5 Patients
        for ($i = 0; $i < 5; $i++) {
            $scenario = $scenarios[$i];

            // Personal Info
            $sex = $i == 3 ? 'F' : ($i % 2 == 0 ? 'M' : 'F'); // Ensure scenario 3 (Prenatal) is Female
            $firstName = $faker->firstName($sex == 'M' ? 'male' : 'female');
            $lastName = $faker->lastName;
            $lastName2 = $faker->lastName;
            $curp = $this->generateCurp($firstName, $lastName, $lastName2, $sex);
            $mobile = '55'.$faker->numerify('########');
            $dob = $faker->dateTimeBetween('-60 years', '-20 years');
            $email = strtolower("paciente{$i}.{$curp}@exclie.test"); // Unique fake email

            $patient = Patient::create([
                'organization_id' => $organization->id,
                'created_by_user_id' => $doctorUser->id,
                'first_name' => $firstName,
                'paternal_last_name' => $lastName,
                'maternal_last_name' => $lastName2,
                'sex' => $sex,
                'birth_date' => $dob,
                'curp' => $curp,
                'email' => $email,
                'mobile_phone' => $mobile,
                'notes' => "Paciente Demo Generado - Caso: {$scenario['condition']}",
            ]);

            $this->command->info("Created Patient: {$firstName} {$lastName} ($curp)");

            // Create User Account for Portal
            $user = User::create([
                'name' => "{$firstName} {$lastName}",
                'email' => $email,
                'password' => Hash::make($mobile), // Password is mobile
            ]);
            $user->assignRole('Paciente');

            // 3. Create 5 Consultations per Patient
            for ($j = 0; $j < 5; $j++) {
                $date = Carbon::now()->subMonths(5 - $j)->subDays(rand(1, 20));

                // Vitals (Vary slightly based on scenario)
                $glucose = $i == 0 ? rand(110, 180) : rand(70, 100);
                $bpSys = $i == 1 ? rand(130, 160) : rand(110, 125);
                $bpDia = $i == 1 ? rand(85, 100) : rand(70, 80);
                $temp = $i == 2 ? rand(375, 395) / 10 : rand(360, 370) / 10;

                $consultation = Consultation::create([
                    'organization_id' => $organization->id,
                    'patient_id' => $patient->id,
                    'doctor_id' => 1, // Assuming usage of doctor_id logic or linking to user
                    'created_by_user_id' => $doctorUser->id,
                    'consulted_at' => $date,
                    'visit_kind' => 'FIRST_VISIT',
                    'clinic_or_hospital' => 'CONSULTORIO',
                    'consult_charge' => rand(500, 1500),

                    // Vitals
                    'pulse' => rand(60, 100),
                    'bp_systolic' => $bpSys,
                    'bp_diastolic' => $bpDia,
                    'respiratory_rate' => rand(12, 20),
                    'temperature_c' => $temp,
                    'oxygen_saturation' => rand(90, 99),
                    'glucose_mg_dl' => $glucose,
                    'weight_kg' => rand(60, 90),
                    'height_m' => 1.70,
                    'bmi' => rand(20, 30),

                    // SOAP
                    'subjective' => "Paciente refiere síntomas de {$scenario['condition']} desde hace 3 días. ".$faker->paragraph,
                    'objective' => 'Paciente consciente, orientado. '.$faker->paragraph,
                    'assessment' => "Cuadro clínico compatible con {$scenario['condition']}.",
                    'plan' => 'Tratamiento farmacológico y medidas generales.',
                    'reason' => "Control de {$scenario['condition']}",
                ]);

                // 3a. Add 5 Prescriptions
                foreach ($scenario['meds'] as $k => $medName) {
                    ConsultationPrescription::create([
                        'consultation_id' => $consultation->id,
                        'medication' => $medName,
                        'dosage' => '1 tableta',
                        'frequency' => 'Cada '.rand(8, 24).' horas',
                        'duration' => rand(5, 14).' días',
                        'notes' => 'Tomar con alimentos',
                    ]);
                }
                // Add filler meds to reach 5
                for ($k = count($scenario['meds']); $k < 5; $k++) {
                    ConsultationPrescription::create([
                        'consultation_id' => $consultation->id,
                        'medication' => $faker->word.' '.rand(10, 500).'mg',
                        'dosage' => '1 capsula',
                        'frequency' => 'Cada 12 horas',
                        'duration' => '7 días',
                        'notes' => 'N/A',
                    ]);
                }

                // 3b. Add 5 Orders (Labs/Imaging)
                foreach ($scenario['labs'] as $k => $labName) {
                    ConsultationOrder::create([
                        'consultation_id' => $consultation->id,
                        'type' => 'laboratory',
                        'content' => $labName,
                        'notes' => 'Ayuno de 8 horas',
                    ]);
                }
                // Filler orders
                for ($k = count($scenario['labs']); $k < 5; $k++) {
                    ConsultationOrder::create([
                        'consultation_id' => $consultation->id,
                        'type' => 'imaging',
                        'content' => 'Estudio Adicional '.$k,
                        'notes' => 'Urgente',
                    ]);
                }

                // 3c. Add 3 CIE-11 Diagnoses
                foreach ($scenario['diagnoses'] as $idx => $diag) {
                    ConsultationDiagnosisCie11::create([
                        'organization_id' => $organization->id,
                        'consultation_id' => $consultation->id,
                        'cie11_code' => $diag['code'],
                        'cie11_title' => $diag['title'],
                        'is_primary' => $idx === 0,
                        'notes' => 'Diagnóstico generado automáticamente',
                    ]);
                }
            }
        }
    }

    private function generateCurp($name, $paternal, $maternal, $sex)
    {
        // Simple faux CURP generator
        $c = substr($paternal, 0, 2);
        $c .= substr($maternal, 0, 1);
        $c .= substr($name, 0, 1);
        $c .= rand(70, 99); // Year
        $c .= rand(10, 12); // Month
        $c .= rand(10, 28); // Day
        $c .= $sex == 'M' ? 'H' : 'M';
        $c .= 'DF';
        $c .= 'R';
        $c .= rand(0, 9);
        $c .= rand(0, 9);
        $c .= rand(0, 9);

        return strtoupper($c);
    }
}
