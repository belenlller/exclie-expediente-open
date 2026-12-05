<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use App\Models\PatientMedication;

/**
 * Cuestionario de entrada del paciente ("Mi historia clínica"): catálogo de
 * pasos, datos de prellenado y resumen de avance.
 *
 * Todo lo que el paciente captura se guarda en el expediente REAL (patients,
 * patient_allergies, patient_antecedents, patient_medications) marcado con la
 * procedencia `source = 'patient_intake'`. Los datos capturados por el personal
 * clínico (source NULL) se muestran como "registrados por tu médico" y el
 * paciente no los puede modificar desde aquí.
 */
final class PatientIntakeService
{
    public const STEPS = [
        'personales',
        'alergias',
        'patologicos',
        'quirurgicos',
        'heredofamiliares',
        'medicamentos',
        'habitos',
        'gineco',
    ];

    /** Lista común de antecedentes personales patológicos (chips en la UI). */
    public const COMMON_CONDITIONS = [
        'Diabetes',
        'Hipertensión arterial',
        'Asma',
        'Enfermedad de la tiroides',
        'Colesterol o triglicéridos altos',
        'Enfermedad del corazón',
        'Enfermedad renal',
        'Epilepsia o convulsiones',
        'Depresión o ansiedad',
        'Cáncer',
        'Gastritis o reflujo',
        'Migraña',
        'VIH',
        'Hepatitis',
    ];

    /** Lista común de antecedentes heredofamiliares. */
    public const COMMON_FAMILY_CONDITIONS = [
        'Diabetes',
        'Hipertensión arterial',
        'Cáncer',
        'Enfermedad del corazón',
        'Infarto o embolia',
        'Enfermedad renal',
        'Enfermedad mental',
        'Obesidad',
    ];

    public const RELATIVES = ['Madre', 'Padre', 'Abuela', 'Abuelo', 'Hermana', 'Hermano', 'Tía', 'Tío', 'Hija', 'Hijo'];

    public const HERED_SEPARATOR = ' — ';

    public static function antecedentType(string $step): ?string
    {
        return match ($step) {
            'patologicos' => 'PATOLOGICO',
            'quirurgicos' => 'QUIRURGICO',
            'heredofamiliares' => 'HEREDOFAMILIAR',
            'habitos' => 'NO_PATOLOGICO',
            'gineco' => 'GINECOLOGICO',
            default => null,
        };
    }

    /** Pasos que aplican a este paciente (gineco-obstétricos solo si sexo F). */
    public function applicableSteps(?Patient $patient): array
    {
        return array_values(array_filter(
            self::STEPS,
            fn (string $step) => $step !== 'gineco' || $patient?->sex === 'F'
        ));
    }

    /** Resumen corto para el portal (banner "Completa tu historia clínica"). */
    public function summary(?Patient $patient): array
    {
        $steps = $this->applicableSteps($patient);
        $done = array_values(array_intersect($steps, (array) ($patient?->intake_progress['completed_steps'] ?? [])));

        return [
            'completed' => (bool) $patient?->intake_completed_at,
            'completed_at' => $patient?->intake_completed_at?->toIso8601String(),
            'updated_at' => $patient?->intake_updated_at?->toIso8601String(),
            'steps_total' => count($steps),
            'steps_done' => count($done),
        ];
    }

    /** Todo lo que necesita la pantalla del cuestionario (prellenado + catálogos). */
    public function screenData(?Patient $patient, ?string $fallbackName = null): array
    {
        $progress = (array) ($patient?->intake_progress ?? []);
        $steps = $this->applicableSteps($patient);
        $completed = array_values(array_intersect($steps, (array) ($progress['completed_steps'] ?? [])));
        $firstPending = collect($steps)->first(fn ($s) => ! in_array($s, $completed, true)) ?? $steps[0];

        return [
            'steps' => $steps,
            'completed_steps' => $completed,
            'resume_step' => $firstPending,
            'completed_at' => $patient?->intake_completed_at?->toIso8601String(),
            'has_record' => (bool) $patient,
            'answers' => [
                'personales' => $this->personal($patient, $fallbackName),
                'alergias' => $this->allergies($patient),
                'patologicos' => $this->antecedentItems($patient, 'PATOLOGICO'),
                'quirurgicos' => $this->antecedentItems($patient, 'QUIRURGICO'),
                'heredofamiliares' => $this->familyItems($patient),
                'medicamentos' => $this->medications($patient, $progress),
                'habitos' => $this->habits($progress),
                'gineco' => $this->gyneco($patient),
            ],
            'catalogs' => [
                'conditions' => self::COMMON_CONDITIONS,
                'family_conditions' => self::COMMON_FAMILY_CONDITIONS,
                'relatives' => self::RELATIVES,
                'blood_types' => ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'],
            ],
        ];
    }

    private function personal(?Patient $p, ?string $fallbackName): array
    {
        $first = $p?->first_name;
        $paternal = $p?->paternal_last_name;

        // Sin expediente todavía: proponer el nombre con el que se registró.
        if (! $p && $fallbackName) {
            $parts = preg_split('/\s+/', trim($fallbackName)) ?: [];
            $first = $parts[0] ?? null;
            $paternal = $parts[1] ?? null;
        }

        return [
            'first_name' => $first,
            'paternal_last_name' => $paternal,
            'maternal_last_name' => $p?->maternal_last_name,
            'birth_date' => $p?->birth_date?->format('Y-m-d'),
            'sex' => $p?->sex,
            'curp' => $p?->curp,
            'mobile_phone' => $p?->mobile_phone,
            'address_street' => $p?->address_street,
            'address_ext_number' => $p?->address_ext_number,
            'address_int_number' => $p?->address_int_number,
            'address_neighborhood' => $p?->address_neighborhood,
            'address_postal_code' => $p?->address_postal_code,
            'address_reference' => $p?->address_reference,
            'emergency_contact_name' => $p?->emergency_contact_name,
            'emergency_phone' => $p?->emergency_phone,
            'emergency_contact_relationship' => $p?->emergency_contact_relationship,
            'blood_type' => $p?->blood_type,
        ];
    }

    private function allergies(?Patient $p): array
    {
        $rows = $p ? PatientAllergy::query()->where('patient_id', $p->id)->where('is_active', true)->get() : collect();
        $mine = $rows->where('source', PatientAllergy::SOURCE_PATIENT_INTAKE);
        $clinical = $rows->whereNull('source');

        // "No tengo alergias conocidas" seleccionado por defecto, salvo que ya
        // haya alergias registradas o el paciente haya dicho lo contrario.
        $noKnown = $mine->isEmpty() && ($p?->no_known_allergies ?? $rows->isEmpty());

        return [
            'no_known_allergies' => (bool) $noKnown,
            'items' => $mine->map(fn ($a) => [
                'allergen' => $a->allergen,
                'allergy_type' => $a->allergy_type,
                'severity' => $a->severity,
                'reaction_description' => $a->reaction_description,
            ])->values()->all(),
            'clinical' => $clinical->map(fn ($a) => ['allergen' => $a->allergen, 'severity' => $a->severity])->values()->all(),
        ];
    }

    private function antecedentItems(?Patient $p, string $type): array
    {
        $rows = $p ? PatientAntecedent::query()->where('patient_id', $p->id)->where('antecedent_type', $type)->get() : collect();
        $mine = $rows->where('source', PatientAntecedent::SOURCE_PATIENT_INTAKE);

        return [
            'denied' => $mine->isNotEmpty() && $mine->every(fn ($a) => $a->is_denied),
            'items' => $mine->reject(fn ($a) => $a->is_denied)->map(fn ($a) => [
                'description' => $a->description,
                'since_text' => $a->since_text,
            ])->values()->all(),
            'clinical' => $rows->whereNull('source')->reject(fn ($a) => $a->is_denied)->pluck('description')->values()->all(),
        ];
    }

    private function familyItems(?Patient $p): array
    {
        $base = $this->antecedentItems($p, 'HEREDOFAMILIAR');
        $base['items'] = array_map(function (array $item) {
            [$condition, $relative] = array_pad(explode(self::HERED_SEPARATOR, (string) $item['description'], 2), 2, null);

            return ['condition' => $condition, 'relative' => $relative];
        }, $base['items']);

        return $base;
    }

    private function medications(?Patient $p, array $progress): array
    {
        $rows = $p ? PatientMedication::query()->where('patient_id', $p->id)->where('active', true)->orderBy('id')->get() : collect();

        return [
            'none' => (bool) ($progress['no_medications'] ?? false) && $rows->isEmpty(),
            'items' => $rows->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'strength' => $m->strength,
                'frequency' => $m->frequency,
            ])->values()->all(),
        ];
    }

    private function habits(array $progress): array
    {
        $h = (array) ($progress['habits'] ?? []);

        return [
            'tabaco' => $h['tabaco'] ?? null,
            'cigarros_dia' => $h['cigarros_dia'] ?? null,
            'alcohol' => $h['alcohol'] ?? null,
            'actividad_fisica' => $h['actividad_fisica'] ?? null,
        ];
    }

    private function gyneco(?Patient $p): array
    {
        $row = $p ? PatientAntecedent::query()
            ->where('patient_id', $p->id)
            ->where('antecedent_type', 'GINECOLOGICO')
            ->where('source', PatientAntecedent::SOURCE_PATIENT_INTAKE)
            ->latest('id')
            ->first() : null;

        return [
            'menarca' => $row?->menarca,
            'fur' => $row?->fur?->format('Y-m-d'),
            'gestas' => $row?->gestas,
            'partos' => $row?->partos,
            'cesareas' => $row?->cesareas,
            'abortos' => $row?->abortos,
            'mpf' => $row?->mpf,
        ];
    }
}
