<?php

declare(strict_types=1);

namespace App\Domain\Demo\Services;

use App\Domain\Identity\Services\CurpService;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\MxState;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Genera el universo dummy de la cuenta demo (100% ficticio, cero PHI):
 * pacientes completos (CURP dummy, contacto, antecedentes, alergias, pivote
 * doctor_patient) y consultas completas (vitales, SOAP, diagnósticos Gen 3,
 * recetas) con histórico de 6-14 meses para que el Residente IA tenga
 * señal clínica que analizar.
 */
final class DemoDataGenerator
{
    /** @var array<string, bool> */
    private array $usedCurps = [];

    private int $seededConsultations = 0;

    public function __construct(
        private readonly CurpService $curpService,
    ) {}

    /**
     * Diagnósticos CIE-10 frecuentes con motivo y receta coherentes.
     * consultation_diagnoses no tiene FK obligatoria al catálogo, así que
     * esto funciona aunque medical_catalogs no esté seedeado.
     */
    private const CLINICAL_POOL = [
        ['code' => 'J02.9', 'dx' => 'Faringitis aguda, no especificada', 'reason' => 'Dolor de garganta', 'rx' => ['medication' => 'Amoxicilina 500mg', 'dosage' => '1 cápsula', 'frequency' => 'cada 8 horas', 'duration' => '7 días']],
        ['code' => 'E11.9', 'dx' => 'Diabetes mellitus tipo 2, sin complicaciones', 'reason' => 'Control de diabetes', 'rx' => ['medication' => 'Metformina 850mg', 'dosage' => '1 tableta', 'frequency' => 'cada 12 horas', 'duration' => '30 días']],
        ['code' => 'I10', 'dx' => 'Hipertensión esencial (primaria)', 'reason' => 'Control de presión arterial', 'rx' => ['medication' => 'Losartán 50mg', 'dosage' => '1 tableta', 'frequency' => 'cada 24 horas', 'duration' => '30 días']],
        ['code' => 'M54.5', 'dx' => 'Lumbago no especificado', 'reason' => 'Dolor lumbar', 'rx' => ['medication' => 'Ibuprofeno 400mg', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '5 días']],
        ['code' => 'J00', 'dx' => 'Rinofaringitis aguda (resfriado común)', 'reason' => 'Tos y malestar general', 'rx' => ['medication' => 'Paracetamol 500mg', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '5 días']],
        ['code' => 'K29.7', 'dx' => 'Gastritis, no especificada', 'reason' => 'Dolor abdominal', 'rx' => ['medication' => 'Omeprazol 20mg', 'dosage' => '1 cápsula', 'frequency' => 'cada 24 horas en ayunas', 'duration' => '14 días']],
        ['code' => 'G43.9', 'dx' => 'Migraña, no especificada', 'reason' => 'Cefalea', 'rx' => ['medication' => 'Sumatriptán 50mg', 'dosage' => '1 tableta al inicio del episodio', 'frequency' => 'máximo 2 al día', 'duration' => 'PRN']],
        ['code' => 'E78.5', 'dx' => 'Hiperlipidemia, no especificada', 'reason' => 'Control de colesterol', 'rx' => ['medication' => 'Atorvastatina 20mg', 'dosage' => '1 tableta', 'frequency' => 'cada 24 horas por la noche', 'duration' => '30 días']],
        ['code' => 'J45.9', 'dx' => 'Asma, no especificada', 'reason' => 'Dificultad respiratoria', 'rx' => ['medication' => 'Salbutamol inhalador 100mcg', 'dosage' => '2 disparos', 'frequency' => 'cada 6 horas PRN', 'duration' => '30 días']],
        ['code' => 'N39.0', 'dx' => 'Infección de vías urinarias, sitio no especificado', 'reason' => 'Ardor al orinar', 'rx' => ['medication' => 'Nitrofurantoína 100mg', 'dosage' => '1 cápsula', 'frequency' => 'cada 6 horas', 'duration' => '7 días']],
        ['code' => 'E66.9', 'dx' => 'Obesidad, no especificada', 'reason' => 'Control de peso', 'rx' => ['medication' => 'Plan nutricional', 'dosage' => 'Dieta 1500 kcal', 'frequency' => 'diario', 'duration' => '90 días']],
        ['code' => 'F41.1', 'dx' => 'Trastorno de ansiedad generalizada', 'reason' => 'Ansiedad e insomnio', 'rx' => ['medication' => 'Sertralina 50mg', 'dosage' => '1 tableta', 'frequency' => 'cada 24 horas', 'duration' => '30 días']],
        ['code' => 'M17.9', 'dx' => 'Gonartrosis, no especificada', 'reason' => 'Dolor de rodilla', 'rx' => ['medication' => 'Diclofenaco 100mg', 'dosage' => '1 tableta', 'frequency' => 'cada 12 horas', 'duration' => '10 días']],
        ['code' => 'E03.9', 'dx' => 'Hipotiroidismo, no especificado', 'reason' => 'Control tiroideo', 'rx' => ['medication' => 'Levotiroxina 100mcg', 'dosage' => '1 tableta en ayunas', 'frequency' => 'cada 24 horas', 'duration' => '30 días']],
        ['code' => 'L20.9', 'dx' => 'Dermatitis atópica, no especificada', 'reason' => 'Comezón y resequedad en piel', 'rx' => ['medication' => 'Hidrocortisona crema 1%', 'dosage' => 'aplicar capa fina', 'frequency' => 'cada 12 horas', 'duration' => '14 días']],
        ['code' => 'H10.9', 'dx' => 'Conjuntivitis, no especificada', 'reason' => 'Ojo rojo con secreción', 'rx' => ['medication' => 'Tobramicina oftálmica 0.3%', 'dosage' => '1 gota en cada ojo', 'frequency' => 'cada 6 horas', 'duration' => '7 días']],
        ['code' => 'A09', 'dx' => 'Diarrea y gastroenteritis de presunto origen infeccioso', 'reason' => 'Diarrea y deshidratación', 'rx' => ['medication' => 'Suero oral', 'dosage' => '1 sobre en 1L de agua', 'frequency' => 'a libre demanda', 'duration' => '3 días']],
        ['code' => 'R51', 'dx' => 'Cefalea', 'reason' => 'Dolor de cabeza', 'rx' => ['medication' => 'Paracetamol 500mg', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '3 días']],
        ['code' => 'J03.9', 'dx' => 'Amigdalitis aguda, no especificada', 'reason' => 'Dolor de garganta y fiebre', 'rx' => ['medication' => 'Penicilina benzatínica 1,200,000 UI', 'dosage' => '1 ámpula IM', 'frequency' => 'dosis única', 'duration' => '1 día']],
        ['code' => 'M62.83', 'dx' => 'Espasmo muscular', 'reason' => 'Contractura cervical', 'rx' => ['medication' => 'Metocarbamol 750mg', 'dosage' => '1 tableta', 'frequency' => 'cada 8 horas', 'duration' => '7 días']],
    ];

    private const ALLERGY_POOL = [
        ['allergy_type' => 'MEDICAMENTO', 'allergen' => 'Penicilina', 'severity' => 'GRAVE', 'reaction_description' => 'Urticaria generalizada y edema facial'],
        ['allergy_type' => 'MEDICAMENTO', 'allergen' => 'Sulfas', 'severity' => 'MODERADA', 'reaction_description' => 'Exantema cutáneo'],
        ['allergy_type' => 'MEDICAMENTO', 'allergen' => 'AINEs (ácido acetilsalicílico)', 'severity' => 'MODERADA', 'reaction_description' => 'Broncoespasmo leve'],
        ['allergy_type' => 'ALIMENTO', 'allergen' => 'Mariscos', 'severity' => 'GRAVE', 'reaction_description' => 'Urticaria y dificultad respiratoria'],
        ['allergy_type' => 'ALIMENTO', 'allergen' => 'Cacahuate', 'severity' => 'ANAFILAXIA', 'reaction_description' => 'Anafilaxia; porta epinefrina autoinyectable'],
        ['allergy_type' => 'AMBIENTAL', 'allergen' => 'Polen', 'severity' => 'LEVE', 'reaction_description' => 'Rinitis estacional'],
        ['allergy_type' => 'AMBIENTAL', 'allergen' => 'Ácaros del polvo', 'severity' => 'LEVE', 'reaction_description' => 'Estornudos y congestión nasal'],
        ['allergy_type' => 'LATEX', 'allergen' => 'Látex', 'severity' => 'MODERADA', 'reaction_description' => 'Dermatitis de contacto'],
    ];

    public function seededConsultations(): int
    {
        return $this->seededConsultations;
    }

    /**
     * Pacientes históricos: registrados entre 6 y 14 meses atrás, ~45% con
     * cadena de seguimiento (PRIMERA_VEZ + 1-5 SUBSECUENTE del mismo
     * diagnóstico primario) y el resto con 1-2 consultas sueltas.
     *
     * @return Collection<int, Patient>
     */
    public function seedHistoricPatients(Organization $org, User $demoUser, Doctor $doctor, int $count): Collection
    {
        $patients = collect();

        for ($i = 0; $i < $count; $i++) {
            $registeredAt = Carbon::now()->subDays(random_int(180, 420))
                ->setTime(random_int(8, 18), random_int(0, 59));

            $patient = $this->createPatient($org, $demoUser, $registeredAt);

            $case = self::CLINICAL_POOL[array_rand(self::CLINICAL_POOL)];

            if ($i % 100 < 45) {
                // Cadena de seguimiento sobre el mismo diagnóstico
                $visits = 1 + random_int(1, 5);
                $consultedAt = $registeredAt->copy()->addDays(random_int(0, 5));

                for ($v = 0; $v < $visits; $v++) {
                    if ($consultedAt->isFuture()) {
                        break;
                    }

                    $this->createConsultation(
                        $org, $demoUser, $doctor, $patient, $case,
                        $consultedAt->copy(),
                        $v === 0 ? 'PRIMERA_VEZ' : 'SUBSECUENTE',
                        chainStep: $v,
                    );

                    $consultedAt->addDays(random_int(21, 56));
                }
            } else {
                // 1-2 consultas sueltas, diagnósticos independientes
                $loose = random_int(1, 2);
                for ($v = 0; $v < $loose; $v++) {
                    $looseCase = self::CLINICAL_POOL[array_rand(self::CLINICAL_POOL)];
                    $consultedAt = Carbon::now()->subDays(random_int(3, 400))
                        ->setTime(random_int(8, 19), random_int(0, 59));

                    if ($consultedAt->lessThan($registeredAt)) {
                        $consultedAt = $registeredAt->copy()->addDays(random_int(0, 10));
                    }
                    if ($consultedAt->isFuture()) {
                        continue;
                    }

                    $this->createConsultation(
                        $org, $demoUser, $doctor, $patient, $looseCase,
                        $consultedAt,
                        $v === 0 ? 'PRIMERA_VEZ' : 'SUBSECUENTE',
                    );
                }
            }

            $patients->push($patient);
        }

        return $patients;
    }

    /**
     * Pacientes recién registrados HOY (aún sin consulta: son la "primera
     * vez" de la agenda del día).
     *
     * @return Collection<int, Patient>
     */
    public function seedNewPatientsToday(Organization $org, User $demoUser, int $count): Collection
    {
        $patients = collect();
        $tz = $org->timezone ?: config('demo.timezone');

        for ($i = 0; $i < $count; $i++) {
            $registeredAt = Carbon::today($tz)->setTime(7, random_int(30, 55))->utc();
            $patients->push($this->createPatient($org, $demoUser, $registeredAt));
        }

        return $patients;
    }

    /**
     * Agenda de HOY: mezcla primera vez (pacientes nuevos) y subsecuentes
     * (históricos), estados variados, ninguna atendida aún.
     *
     * @param  Collection<int, Patient>  $historic
     * @param  Collection<int, Patient>  $new
     */
    public function seedTodayAgenda(Organization $org, User $demoUser, Doctor $doctor, Collection $historic, Collection $new, int $min): int
    {
        $tz = $org->timezone ?: config('demo.timezone');
        $types = AppointmentType::where('user_id', $demoUser->id)->orderBy('order')->get();
        $firstVisitType = $types->firstWhere('name', 'Consulta de primera vez');
        $followUpType = $types->firstWhere('name', 'Consulta subsecuente');

        $subsequentCount = max($min - $new->count(), 0);
        $lineup = $new->map(fn (Patient $p) => ['patient' => $p, 'first' => true])
            ->concat(
                $historic->shuffle()->take($subsequentCount)
                    ->map(fn (Patient $p) => ['patient' => $p, 'first' => false])
            )
            ->shuffle()
            ->values();

        $created = 0;
        $slot = Carbon::today($tz)->setTime(9, 0);

        foreach ($lineup as $index => $entry) {
            /** @var Patient $patient */
            $patient = $entry['patient'];
            $type = $entry['first'] ? $firstVisitType : $followUpType;
            $duration = $type?->duration ?? 30;

            $start = $slot->copy();
            $end = $slot->copy()->addMinutes($duration);
            $slot->addMinutes($duration + random_int(0, 10));

            // Estados: los primeros del día ya llegaron, luego confirmadas, resto agendadas
            [$status, $arrivedAt, $inOffice] = match (true) {
                $index < 4 => [Appointment::STATUS_WAITING, $start->copy()->subMinutes(random_int(5, 20))->utc(), true],
                $index < 9 => [Appointment::STATUS_CONFIRMED, null, false],
                default => [Appointment::STATUS_SCHEDULED, null, false],
            };

            Appointment::factory()->create([
                'user_id' => $demoUser->id,
                'doctor_id' => $doctor->id,
                'patient_id' => $patient->id,
                'patient_name' => $patient->full_name,
                'appointment_type_id' => $type?->id,
                'title' => $entry['first'] ? 'Primera Vez' : 'Seguimiento',
                'start' => $start->copy()->utc(),
                'end' => $end->copy()->utc(),
                'status' => $status,
                'arrived_at' => $arrivedAt,
                'is_in_office' => $inOffice,
                'phone' => $patient->mobile_phone,
                'notes' => null,
            ]);

            $created++;
        }

        return $created;
    }

    private function createPatient(Organization $org, User $demoUser, Carbon $registeredAt): Patient
    {
        $state = MxState::query()->inRandomOrder()->first();

        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $demoUser->id,
            'birth_state_id' => $state?->id,
            'address_state_id' => $state?->id,
            'mobile_phone' => '614'.random_int(1000000, 9999999),
            'created_at' => $registeredAt,
            'updated_at' => $registeredAt,
        ]);

        $patient->forceFill([
            'curp' => $this->uniqueDummyCurp($patient, $state?->curp_code ?? 'CH'),
        ])->save();

        // Visibilidad clínica: sin este pivote el médico demo no ve al paciente
        $patient->doctors()->syncWithoutDetaching([
            $demoUser->id => ['role' => 'owner', 'access_granted_at' => $registeredAt],
        ]);

        PatientAntecedent::factory()
            ->count(random_int(1, 4))
            ->create([
                'organization_id' => $org->id,
                'patient_id' => $patient->id,
                'created_by_user_id' => $demoUser->id,
            ]);

        if (random_int(1, 100) <= 35) {
            $allergy = self::ALLERGY_POOL[array_rand(self::ALLERGY_POOL)];
            PatientAllergy::create($allergy + [
                'organization_id' => $org->id,
                'patient_id' => $patient->id,
                'is_active' => true,
                'created_by_user_id' => $demoUser->id,
            ]);
        }

        return $patient;
    }

    /** @param array{code: string, dx: string, reason: string, rx: array<string, string>} $case */
    private function createConsultation(
        Organization $org,
        User $demoUser,
        Doctor $doctor,
        Patient $patient,
        array $case,
        Carbon $consultedAt,
        string $visitKind,
        int $chainStep = 0,
    ): Consultation {
        // Evolución leve pero coherente de peso/TA a lo largo de una cadena
        $weight = round((float) random_int(5500, 9200) / 100 - ($chainStep * 0.4), 2);
        $height = round((float) random_int(150, 185) / 100, 2);

        $consultation = Consultation::factory()->create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'created_by_user_id' => $demoUser->id,
            'consulted_at' => $consultedAt,
            'visit_kind' => $visitKind,
            'reason' => $case['reason'],
            'assessment' => $case['dx'].($visitKind === 'SUBSECUENTE' ? ' — en seguimiento, evolución favorable.' : '.'),
            'weight_kg' => $weight,
            'height_m' => $height,
            'bmi' => round($weight / ($height * $height), 1),
            'bp_systolic' => random_int(108, 138) - ($chainStep * 2),
            'bp_diastolic' => random_int(68, 88) - $chainStep,
            'is_approved' => true,
            'created_at' => $consultedAt,
            'updated_at' => $consultedAt,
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

        $this->seededConsultations++;

        return $consultation;
    }

    private function uniqueDummyCurp(Patient $patient, string $stateCode): string
    {
        $base = $this->curpService->generateBase(
            $patient->first_name,
            $patient->paternal_last_name,
            $patient->maternal_last_name,
            Carbon::parse($patient->birth_date ?? '1980-01-01'),
            $patient->sex,
            $stateCode,
        );

        do {
            $curp = $base.strtoupper(Str::random(1)).random_int(0, 9);
        } while (isset($this->usedCurps[$curp]));

        $this->usedCurps[$curp] = true;

        return $curp;
    }
}
