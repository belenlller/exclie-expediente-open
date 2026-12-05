<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Services\ClinicalAiAccess;
use App\Domain\Clinical\Services\PatientAllergyStatusService;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\Scopes\DoctorPatientScope;
use App\Models\User;

class GetPatientContextAction
{
    public function __construct(private readonly PatientAllergyStatusService $allergyStatus) {}

    /**
     * @param  User|null  $viewer  Quien dicta. Si no ve todas las consultas del paciente (sin view_all_consultations),
     *                             al modelo solo van las que escribió, como en el expediente (revisión de acceso a la IA,
     *                             2026-11-28). La forma del JSON no cambia.
     */
    public function __invoke(int $patientId, ?User $viewer = null): array
    {
        // Segunda barrera: con quien dicta, solo un paciente de su establecimiento actual (el scope global deja pasar a
        // Super Admin y Administrador de cualquier establecimiento; 2026-11-29). La visibilidad completa la revisa
        // VoiceApiController::authorizePatient antes de llegar aquí.
        $patient = Patient::query()
            ->when($viewer !== null, fn ($q) => $q->where('organization_id', (int) $viewer->current_organization_id))
            ->findOrFail($patientId);
        $ownerId = $viewer !== null ? app(ClinicalAiAccess::class)->consultationOwnerFilter($patient, $viewer) : null;

        $patient->load([
            'antecedents',
            'consultations' => fn ($q) => $q->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
                ->latest()->take(10),
            'consultations.diagnoses',
            'consultations.prescriptions',
        ]);

        [$status, $current, $inactive] = $this->allergies($patient);

        return [
            'demographics' => [
                'name' => $patient->full_name,
                'age' => $patient->age,
                'sex' => $patient->sex,
                'birth_date' => $patient->birth_date?->toDateString(),
            ],
            // Columnas reales de patient_allergies y patient_antecedents. Antes se leían `name`, `reaction` y `type`, que
            // no existen: las alergias llegaban al modelo sin nombre y no podía avisar de una receta contraindicada
            // (seguimiento 2 de la revisión de seguridad, 2026-11-25). Las claves del JSON no cambian: el microservicio
            // lee `name`, `severity`, `reaction` y `type`; `allergy_type`, `is_active` e `is_denied` se agregan.
            //
            // Seguimiento 3: el dictado arma «- Alergias: …» con el `name` de cada elemento de `allergies` y no mira
            // `is_active` (voice-microservice/app/prompts/dictation_system.py). Aquí va lo mismo que el panel de alergias
            // de la consulta (PatientAllergyStatusService): solo lo vigente, incluidas las alergias del texto de
            // antecedentes de v1. Lo superado (is_active = 0) va aparte en `inactive_allergies`, y el estado en
            // `allergy_status`: 'present', 'denied' (niega alergias) o 'unknown' (no interrogado). Claves nuevas.
            'allergy_status' => $status,
            'allergies' => $current,
            'inactive_allergies' => $inactive,
            'antecedents' => $patient->antecedents->take(25)->map(fn ($a) => [
                'type' => $a->antecedent_type,
                'description' => $a->description,
                'is_denied' => (bool) $a->is_denied,
            ])->values(),
            'active_medications' => $this->getActiveMedications($patient),
            'previous_consultations' => $patient->consultations->map(fn ($c) => [
                'id' => $c->id,
                'date' => $c->created_at->toDateString(),
                'reason' => $c->reason,
                'diagnoses' => $c->diagnoses->pluck('description')->toArray(),
            ])->values(),
            'summary' => $this->buildSummary($patient, $status, $current, $inactive),
        ];
    }

    /**
     * Estado de alergias, vigentes e inactivas, con la misma fuente que el panel de la consulta.
     *
     * @return array{0: string, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function allergies(Patient $patient): array
    {
        $state = $this->allergyStatus->resolve($patient);

        $row = fn (PatientAllergy $a) => [
            'name' => $a->allergen,
            'allergy_type' => $a->allergy_type,
            'severity' => $a->severity,
            'reaction' => $a->reaction_description,
            'is_active' => (bool) $a->is_active,
            'source' => $a->source === PatientAllergy::SOURCE_PATIENT_INTAKE ? 'paciente' : 'registro',
        ];

        // Sin DoctorPatientScope, como PatientAllergyStatusService::resolve: el paciente ya pasó por el scope (la ruta y
        // el findOrFail de arriba), y el de PatientAllergy no tiene la rama del creador, así que al médico que creó al
        // paciente sin fila en doctor_patient se le perdían sus alergias. SoftDeletes sigue aplicando.
        $recorded = PatientAllergy::withoutGlobalScope(DoctorPatientScope::class)
            ->where('patient_id', $patient->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $current = $recorded->filter(fn (PatientAllergy $a) => (bool) $a->is_active)->map($row)
            ->concat(collect($state['allergies'])->where('source', 'antecedente')->map(fn (array $a) => [
                'name' => $a['allergen'],
                'allergy_type' => null,
                'severity' => null,
                'reaction' => null,
                'is_active' => true,
                'source' => 'antecedente',
            ]))
            ->values()
            ->all();

        $inactive = $recorded->reject(fn (PatientAllergy $a) => (bool) $a->is_active)->map($row)->values()->all();

        return [$state['status'], $current, $inactive];
    }

    private function getActiveMedications(Patient $patient): array
    {
        $medications = [];
        foreach ($patient->consultations as $consultation) {
            foreach ($consultation->prescriptions as $prescription) {
                // consultation_prescriptions guarda `medication`, `dosage` y `frequency` (no `name` ni `dose`).
                $medications[] = [
                    'name' => $prescription->medication ?? '',
                    'dose' => $prescription->dosage ?? '',
                    'frequency' => $prescription->frequency ?? '',
                    'started' => $consultation->created_at->toDateString(),
                ];
            }
        }

        return collect($medications)->unique('name')->take(20)->values()->toArray();
    }

    /**
     * @param  list<array<string, mixed>>  $current
     * @param  list<array<string, mixed>>  $inactive
     */
    private function buildSummary(Patient $patient, string $status, array $current, array $inactive): string
    {
        $parts = [
            "Paciente {$patient->full_name}, {$patient->age} años, {$patient->sex}.",
        ];

        // Lo que ve el médico en el panel de alergias: lo vigente con su severidad, «niega alergias» o nada registrado.
        // Lo superado va en su propia frase para que el modelo no lo tome por vigente, pero no se quita.
        $parts[] = match ($status) {
            'present' => 'Alergias vigentes: '.collect($current)
                ->map(fn (array $a) => $a['name'].($a['severity'] ? ' ('.mb_strtolower($a['severity']).')' : ''))
                ->implode(', ').'.',
            'denied' => 'Niega alergias.',
            default => 'Alergias: sin registro (no interrogado).',
        };

        if ($inactive !== []) {
            $parts[] = 'Alergias inactivas (superadas, ya no vigentes): '.collect($inactive)->pluck('name')->implode(', ').'.';
        }

        return implode(' ', $parts);
    }
}
