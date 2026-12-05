<?php

declare(strict_types=1);

namespace App\Domain\Demo\Services;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Construye el escenario base del sandbox demo SIN factories ni Faker.
 *
 * Motivo: producción se instala con `composer install --no-dev`, así que
 * fakerphp NO existe allí. El DemoDataGenerator original usa factories y por
 * eso nunca pudo correr en prod. Este builder usa catálogos fijos y sólo
 * Model::create(), de modo que el mismo código funciona en dev y en prod.
 */
final class DemoScenarioBuilder
{
    /** Pacientes ficticios: nombres verosímiles, ningún dato real. */
    private const PEOPLE = [
        ['Mariana', 'Robledo', 'Sáenz', 'F', '1979-04-18'],
        ['Jorge', 'Villalobos', 'Terán', 'M', '1966-11-02'],
        ['Rosa María', 'Escalante', 'Nieto', 'F', '1954-07-25'],
        ['Andrés', 'Camacho', 'Ordóñez', 'M', '1988-02-14'],
        ['Lucía', 'Fuentes', 'Berman', 'F', '1995-09-30'],
        ['Tomás', 'Ibarra', 'Quintana', 'M', '1972-05-08'],
        ['Elena', 'Salcido', 'Mora', 'F', '1961-12-19'],
        ['Rubén', 'Zamora', 'Prieto', 'M', '2001-03-05'],
        ['Alicia', 'Domínguez', 'Rueda', 'F', '1983-08-11'],
        ['Héctor', 'Nájera', 'Cortés', 'M', '1949-06-27'],
    ];

    /** Casos clínicos con su CIE-10 y receta coherente. */
    private const CASES = [
        ['reason' => 'Cefalea de dos semanas de evolución', 'dx' => 'Cefalea tensional episódica', 'code' => 'G44.2', 'rx' => ['medication' => 'Paracetamol 500 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 8 h por razón necesaria', 'duration' => '5 días', 'route' => 'Oral']],
        ['reason' => 'Control de presión arterial', 'dx' => 'Hipertensión esencial (primaria)', 'code' => 'I10', 'rx' => ['medication' => 'Losartán 50 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 24 h', 'duration' => '30 días', 'route' => 'Oral']],
        ['reason' => 'Dolor faríngeo y fiebre', 'dx' => 'Faringitis aguda', 'code' => 'J02.9', 'rx' => ['medication' => 'Amoxicilina 500 mg', 'dosage' => '1 cápsula', 'frequency' => 'Cada 8 h', 'duration' => '7 días', 'route' => 'Oral']],
        ['reason' => 'Revisión de glucosa en ayuno', 'dx' => 'Diabetes mellitus tipo 2 sin complicaciones', 'code' => 'E11.9', 'rx' => ['medication' => 'Metformina 850 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 12 h con alimentos', 'duration' => '30 días', 'route' => 'Oral']],
        ['reason' => 'Dolor lumbar tras esfuerzo', 'dx' => 'Lumbalgia no especificada', 'code' => 'M54.5', 'rx' => ['medication' => 'Naproxeno 250 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 12 h', 'duration' => '5 días', 'route' => 'Oral']],
        ['reason' => 'Congestión nasal y estornudos', 'dx' => 'Rinitis alérgica estacional', 'code' => 'J30.2', 'rx' => ['medication' => 'Loratadina 10 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 24 h', 'duration' => '10 días', 'route' => 'Oral']],
    ];

    /**
     * @return Collection<int, Patient> pacientes creados (el primero es el protagonista)
     */
    public function build(Organization $org, User $doctorUser, Doctor $doctor, int $patientCount, int $appointmentsToday): Collection
    {
        $patients = collect();
        $total = max(1, min($patientCount, count(self::PEOPLE)));

        for ($i = 0; $i < $total; $i++) {
            [$first, $paternal, $maternal, $sex, $birth] = self::PEOPLE[$i];

            $patient = Patient::create([
                'organization_id' => $org->id,
                'created_by_user_id' => $doctorUser->id,
                'first_name' => $first,
                'paternal_last_name' => $paternal,
                'maternal_last_name' => $maternal,
                'sex' => $sex,
                'birth_date' => $birth,
                'nationality' => 'Mexicana',
                'mobile_phone' => '614'.str_pad((string) (1000000 + $i * 137), 7, '0', STR_PAD_LEFT),
                'blood_type' => ['O+', 'A+', 'B+', 'O-'][$i % 4],
                'medical_notes' => 'Paciente de demostración — datos ficticios.',
            ]);

            // Pivote de visibilidad: sin esto el expediente no aparece.
            DB::table('doctor_patient')->insert([
                'patient_id' => $patient->id,
                'user_id' => $doctorUser->id,
                'role' => 'owner',
                'permissions' => json_encode(['view_all_consultations' => true]),
                'granted_by_user_id' => $doctorUser->id,
                'access_granted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Historial: el protagonista lleva más consultas que el resto.
            $visits = $i === 0 ? 4 : (($i % 3) + 1);
            for ($v = 0; $v < $visits; $v++) {
                $this->createConsultation(
                    $org, $doctorUser, $doctor, $patient,
                    self::CASES[($i + $v) % count(self::CASES)],
                    now()->subDays(($visits - $v) * 21 + $i),
                    $v === 0 ? 'PRIMERA_VEZ' : 'SUBSECUENTE',
                    $v,
                );
            }

            $patients->push($patient);
        }

        $this->todayAgenda($patients, $doctorUser, $doctor, $appointmentsToday);

        return $patients;
    }

    private function createConsultation(
        Organization $org,
        User $doctorUser,
        Doctor $doctor,
        Patient $patient,
        array $case,
        \Carbon\Carbon $consultedAt,
        string $visitKind,
        int $step,
    ): Consultation {
        $weight = round(58 + ($patient->id % 30) - ($step * 0.6), 1);
        $height = round(1.55 + (($patient->id % 25) / 100), 2);

        $consultation = Consultation::create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'created_by_user_id' => $doctorUser->id,
            'created_by' => $doctorUser->id,
            'consulted_at' => $consultedAt,
            'visit_kind' => $visitKind,
            'reason' => $case['reason'],
            'subjective' => 'Acude por '.mb_strtolower($case['reason']).'. Refiere evolución sin datos de alarma. Niega fiebre, pérdida de peso o síntomas neurológicos.',
            'objective' => 'Consciente, orientado, hidratado, afebril. Buen estado general. Cardiopulmonar sin agregados. Abdomen blando, depresible, sin dolor a la palpación.',
            'assessment' => $case['dx'].($visitKind === 'SUBSECUENTE' ? ' — en seguimiento, evolución favorable.' : '.'),
            'plan' => "1) Manejo farmacológico según receta.\n2) Medidas generales y vigilancia de datos de alarma.\n3) Cita de control en 3 a 4 semanas.",
            'weight_kg' => $weight,
            'height_m' => $height,
            'bmi' => round($weight / ($height * $height), 1),
            'bp_systolic' => 112 + ($step * 2),
            'bp_diastolic' => 72 + $step,
            'pulse' => 68 + ($patient->id % 12),
            'temperature_c' => 36.5,
            'oxygen_saturation' => 97,
            'consult_charge' => 900,
            'is_approved' => true,
        ]);

        ConsultationDiagnosis::create([
            'consultation_id' => $consultation->id,
            'code_system' => 'icd10',
            'code' => $case['code'],
            'description' => $case['dx'],
            'is_primary' => true,
        ]);

        ConsultationPrescription::create($case['rx'] + [
            'consultation_id' => $consultation->id,
            'notes' => $visitKind === 'SUBSECUENTE' ? 'Continuar esquema previo.' : null,
        ]);

        return $consultation;
    }

    /** Agenda del día: para que el tablero no se vea vacío al entrar. */
    private function todayAgenda(Collection $patients, User $doctorUser, Doctor $doctor, int $count): void
    {
        if ($count < 1 || $patients->isEmpty()) {
            return;
        }

        $hour = 9;
        foreach ($patients->take($count) as $patient) {
            $start = now()->setTime($hour, 0);

            Appointment::create([
                'user_id' => $doctorUser->id,
                'doctor_id' => $doctor->id,
                'patient_id' => $patient->id,
                'patient_name' => trim($patient->first_name.' '.$patient->paternal_last_name),
                'title' => 'Consulta subsecuente',
                'start' => $start,
                'end' => $start->copy()->addMinutes(30),
                'status' => 'scheduled',
                'is_in_office' => true,
            ]);

            $hour++;
        }
    }
}
