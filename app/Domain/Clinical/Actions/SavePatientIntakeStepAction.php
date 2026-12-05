<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\SavePatientIntakeStepDTO;
use App\Domain\Clinical\Services\PatientIntakeService;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use App\Models\PatientMedication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guarda un paso del cuestionario de entrada en el expediente REAL del paciente,
 * con procedencia `patient_intake`.
 *
 * Reglas:
 * - Solo reemplaza lo que el propio paciente capturó antes (source=patient_intake).
 *   Lo registrado por el personal clínico (source NULL) no se toca.
 * - Los reemplazos son soft-delete (quedan en la base, NOM-004).
 * - El primer paso (datos personales) crea el expediente del paciente que se
 *   registró solo, en su organización personal aislada.
 */
final class SavePatientIntakeStepAction
{
    public function __construct(private readonly PatientIntakeService $intake) {}

    public function execute(SavePatientIntakeStepDTO $dto): Patient
    {
        $patient = DB::transaction(function () use ($dto) {
            $patient = self::resolvePatient($dto->user);

            if ($dto->step === 'personales') {
                $patient = $this->savePersonal($dto->user, $patient, $dto->data);
            }

            if (! $patient) {
                throw ValidationException::withMessages(['step' => 'Primero completa tus datos personales.']);
            }

            $progress = (array) ($patient->intake_progress ?? []);

            match ($dto->step) {
                'alergias' => $this->saveAllergies($dto->user, $patient, $dto->data),
                'patologicos', 'quirurgicos' => $this->saveAntecedentItems($dto->user, $patient, $dto->step, $dto->data),
                'heredofamiliares' => $this->saveFamily($dto->user, $patient, $dto->data),
                'medicamentos' => $progress['no_medications'] = $this->saveMedications($dto->user, $patient, $dto->data),
                'habitos' => $progress['habits'] = $this->saveHabits($dto->user, $patient, $dto->data),
                'gineco' => $this->saveGyneco($dto->user, $patient, $dto->data),
                default => null,
            };

            $completed = array_values(array_unique(array_merge((array) ($progress['completed_steps'] ?? []), [$dto->step])));
            $progress['completed_steps'] = $completed;

            $patient->intake_progress = $progress;
            $patient->intake_updated_at = now();

            $pending = array_diff($this->intake->applicableSteps($patient), $completed);
            if (empty($pending) && ! $patient->intake_completed_at) {
                $patient->intake_completed_at = now();
            }

            $patient->save();

            return $patient;
        }, attempts: 3);

        Log::info('Cuestionario de entrada: paso guardado', [
            'user_id' => $dto->user->id,
            'patient_id' => $patient->id,
            'step' => $dto->step,
        ]);

        return $patient;
    }

    /** Expediente del paciente autenticado (mismo criterio que su perfil). */
    public static function resolvePatient(User $user): ?Patient
    {
        return $user->primaryPatientRecord($user->current_organization_id ?? null)
            ?? $user->primaryPatientRecord();
    }

    private function savePersonal(User $user, ?Patient $patient, array $data): Patient
    {
        if (! $patient) {
            $orgId = $this->personalOrganizationId($user);
            $this->assertCurpFree($orgId, $data['curp'] ?? null, null);

            $patient = new Patient;
            $patient->forceFill([
                'organization_id' => $orgId,
                'user_id' => $user->id,
                'created_by_user_id' => $user->id,
                'email' => $user->email,
            ]);
        } else {
            $this->assertCurpFree((int) $patient->organization_id, $data['curp'] ?? null, $patient->id);
        }

        $patient->fill($data);
        $patient->save();

        return $patient;
    }

    /**
     * Organización personal del paciente que se registró solo. Si no la tiene
     * (cuenta anterior a este flujo), se le crea una — nunca la org 1.
     */
    private function personalOrganizationId(User $user): int
    {
        $current = $user->currentOrganization;
        if ($current && $current->isPatientPersonal()) {
            return (int) $current->id;
        }

        $org = Organization::create([
            'kind' => Organization::KIND_PATIENT_PERSONAL,
            'name' => 'Expediente personal #'.$user->id,
            'slug' => 'personal-'.$user->id.'-'.Str::lower(Str::random(6)),
            'status' => 'active',
        ]);

        $user->forceFill(['current_organization_id' => $org->id])->save();

        return (int) $org->id;
    }

    private function assertCurpFree(int $orgId, ?string $curp, ?int $exceptPatientId): void
    {
        if (! $curp) {
            return;
        }

        $taken = Patient::withoutGlobalScopes()
            ->withTrashed()
            ->where('organization_id', $orgId)
            ->where('curp', $curp)
            ->when($exceptPatientId, fn ($q) => $q->whereKeyNot($exceptPatientId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['curp' => 'Esta CURP ya está registrada en otro expediente. Verifícala o déjala en blanco.']);
        }
    }

    private function saveAllergies(User $user, Patient $patient, array $data): void
    {
        PatientAllergy::query()
            ->where('patient_id', $patient->id)
            ->where('source', PatientAllergy::SOURCE_PATIENT_INTAKE)
            ->delete();

        $noKnown = (bool) $data['no_known_allergies'];

        if (! $noKnown) {
            foreach ((array) ($data['items'] ?? []) as $item) {
                PatientAllergy::create([
                    'organization_id' => $patient->organization_id,
                    'patient_id' => $patient->id,
                    'allergy_type' => $item['allergy_type'],
                    'allergen' => trim($item['allergen']),
                    'severity' => $item['severity'],
                    'reaction_description' => $item['reaction_description'] ?? null,
                    'is_active' => true,
                    'notes' => 'Reportada por el paciente en su cuestionario de entrada.',
                    'created_by_user_id' => $user->id,
                    'source' => PatientAllergy::SOURCE_PATIENT_INTAKE,
                ]);
            }
        }

        $patient->no_known_allergies = $noKnown;
    }

    private function saveAntecedentItems(User $user, Patient $patient, string $step, array $data): void
    {
        $type = PatientIntakeService::antecedentType($step);
        $this->clearIntakeAntecedents($patient, $type);

        if ((bool) $data['denied']) {
            $label = $step === 'quirurgicos' ? 'quirúrgicos' : 'personales patológicos';
            $this->createAntecedent($user, $patient, $type, "Niega antecedentes {$label}", ['is_denied' => true]);

            return;
        }

        foreach ((array) ($data['items'] ?? []) as $item) {
            $this->createAntecedent($user, $patient, $type, trim($item['description']), [
                'since_text' => $item['since_text'] ?? null,
            ]);
        }
    }

    private function saveFamily(User $user, Patient $patient, array $data): void
    {
        $this->clearIntakeAntecedents($patient, 'HEREDOFAMILIAR');

        if ((bool) $data['denied']) {
            $this->createAntecedent($user, $patient, 'HEREDOFAMILIAR', 'Niega antecedentes heredofamiliares', ['is_denied' => true]);

            return;
        }

        foreach ((array) ($data['items'] ?? []) as $item) {
            $description = trim($item['condition']);
            if (! empty($item['relative'])) {
                $description .= PatientIntakeService::HERED_SEPARATOR.trim($item['relative']);
            }
            $this->createAntecedent($user, $patient, 'HEREDOFAMILIAR', $description);
        }
    }

    /** @return bool no_medications */
    private function saveMedications(User $user, Patient $patient, array $data): bool
    {
        $none = (bool) $data['none'];
        $items = $none ? [] : (array) ($data['items'] ?? []);

        $active = PatientMedication::query()->where('patient_id', $patient->id)->where('active', true)->get()->keyBy('id');
        $keptIds = [];

        foreach ($items as $item) {
            $fields = [
                'name' => trim($item['name']),
                'strength' => $item['strength'] ?? null,
                'frequency' => $item['frequency'] ?? null,
            ];

            $existing = ! empty($item['id']) ? $active->get((int) $item['id']) : null;
            if ($existing) {
                $existing->fill($fields)->save();
                $keptIds[] = $existing->id;

                continue;
            }

            PatientMedication::create($fields + [
                'patient_id' => $patient->id,
                'user_id' => $user->id,
                'active' => true,
                'reminders' => false,
                'started_at' => now(),
                'notes' => 'Registrado en el cuestionario de entrada.',
            ]);
        }

        // Lo que ya no reporta: se desactiva (no se borra).
        $active->except($keptIds)->each(fn (PatientMedication $m) => $m->forceFill(['active' => false])->save());

        return $none;
    }

    /** @return array<string, mixed> respuestas crudas (para prellenar) */
    private function saveHabits(User $user, Patient $patient, array $data): array
    {
        $this->clearIntakeAntecedents($patient, 'NO_PATOLOGICO');

        $tabaco = match ($data['tabaco']) {
            'nunca' => ['Tabaquismo: nunca ha fumado', true],
            'exfumador' => ['Tabaquismo: exfumador', false],
            default => ['Tabaquismo: fuma actualmente'.(! empty($data['cigarros_dia']) ? " ({$data['cigarros_dia']} cigarros al día)" : ''), false],
        };
        $this->createAntecedent($user, $patient, 'NO_PATOLOGICO', $tabaco[0], ['is_denied' => $tabaco[1]]);

        $alcohol = match ($data['alcohol']) {
            'no' => ['Alcohol: no consume', true],
            'ocasional' => ['Alcohol: consumo ocasional', false],
            default => ['Alcohol: consumo frecuente', false],
        };
        $this->createAntecedent($user, $patient, 'NO_PATOLOGICO', $alcohol[0], ['is_denied' => $alcohol[1]]);

        if (! empty($data['actividad_fisica'])) {
            $actividad = match ($data['actividad_fisica']) {
                'sedentario' => 'Actividad física: sedentario',
                '1-2' => 'Actividad física: 1 a 2 días por semana',
                '3-4' => 'Actividad física: 3 a 4 días por semana',
                default => 'Actividad física: 5 o más días por semana',
            };
            $this->createAntecedent($user, $patient, 'NO_PATOLOGICO', $actividad);
        }

        return array_intersect_key($data, array_flip(['tabaco', 'cigarros_dia', 'alcohol', 'actividad_fisica']));
    }

    private function saveGyneco(User $user, Patient $patient, array $data): void
    {
        if ((bool) ($data['skip'] ?? false)) {
            return;
        }

        $this->clearIntakeAntecedents($patient, 'GINECOLOGICO');

        $fields = array_intersect_key($data, array_flip(['menarca', 'fur', 'gestas', 'partos', 'cesareas', 'abortos', 'mpf']));
        if (empty(array_filter($fields, fn ($v) => $v !== null && $v !== ''))) {
            return;
        }

        $this->createAntecedent($user, $patient, 'GINECOLOGICO', 'Antecedentes gineco-obstétricos reportados por la paciente', $fields);
    }

    private function clearIntakeAntecedents(Patient $patient, string $type): void
    {
        PatientAntecedent::query()
            ->where('patient_id', $patient->id)
            ->where('antecedent_type', $type)
            ->where('source', PatientAntecedent::SOURCE_PATIENT_INTAKE)
            ->delete();
    }

    private function createAntecedent(User $user, Patient $patient, string $type, string $description, array $extra = []): PatientAntecedent
    {
        return PatientAntecedent::create(array_merge([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'antecedent_type' => $type,
            'description' => $description,
            'is_denied' => false,
            'created_by_user_id' => $user->id,
            'source' => PatientAntecedent::SOURCE_PATIENT_INTAKE,
        ], $extra));
    }
}
