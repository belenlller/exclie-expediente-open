<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use App\Models\ConsultationStudyOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Aplica los structured_documents generados por el dictado IA a la consulta.
 *
 * - SOAP → consultation.{reason, subjective, objective, assessment, plan}
 * - vital_signs → columnas de signos vitales (sólo si son null/0 actualmente)
 * - diagnoses → consultation_diagnoses
 * - prescriptions → consultation_prescriptions
 * - study_requests → consultation_study_orders
 * - patient_indications → concatenado a extra_notes
 *
 * Política: NO sobreescribe campos que el médico ya llenó manualmente.
 *
 * Como toda edición, antes de tocar la consulta guarda su versión previa completa y después deja la entrada en la
 * bitácora (D-15, auditoría 2026-11-28). Antes el dictado la modificaba sin ninguna de las dos.
 */
final class ApplyVoiceDictationToConsultationAction
{
    public function __construct(private readonly RecordConsultationVersionAction $recordVersion) {}

    /**
     * @param  int|null  $dictatedByUserId  quien dictó (el usuario del JWT); queda como autor de la versión
     */
    public function __invoke(int $consultationId, array $structuredDocuments, ?int $dictatedByUserId = null): Consultation
    {
        $consultation = DB::transaction(function () use ($consultationId, $structuredDocuments, $dictatedByUserId) {
            // Candado de la consulta antes de leerla: la versión previa sale de lo último confirmado.
            $consultation = Consultation::query()->lockForUpdate()->findOrFail($consultationId);

            $this->recordVersion->execute($consultation, editedByUserId: $dictatedByUserId);

            $this->applySoapNote($consultation, $structuredDocuments['soap_note'] ?? []);
            $this->applyReason($consultation, $structuredDocuments['reason'] ?? null);
            $this->applyVitalSigns($consultation, $structuredDocuments['vital_signs'] ?? []);
            $this->applyPatientIndications($consultation, $structuredDocuments['patient_indications'] ?? null);

            $consultation->save();

            $this->applyDiagnoses($consultation, $structuredDocuments['diagnoses'] ?? []);
            $this->applyPrescriptions($consultation, $structuredDocuments['prescriptions'] ?? []);
            $this->applyStudyRequests($consultation, $structuredDocuments['study_requests'] ?? []);

            return $consultation->refresh();
        }, attempts: 3);

        // Pasadas 24 h la edición en pantalla pide motivo; el dictado no tiene dónde capturarlo: queda señalado aquí.
        ClinicalAuditLogger::log('consultation.updated', $consultation, request(), [
            'via' => 'dictado',
            'version' => (int) $consultation->versions()->max('version'),
            'requires_edit_reason' => $consultation->requiresEditReason(),
        ]);

        return $consultation;
    }

    private function applySoapNote(Consultation $consultation, array $soap): void
    {
        foreach (['subjective', 'objective', 'assessment', 'plan'] as $field) {
            $value = trim((string) ($soap[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            if (empty(trim((string) $consultation->{$field}))) {
                $consultation->{$field} = $value;
            }
        }
    }

    private function applyReason(Consultation $consultation, ?string $reason): void
    {
        if (! $reason || trim($reason) === '') {
            return;
        }
        if (! empty(trim((string) $consultation->reason))) {
            return;
        }
        $consultation->reason = mb_substr(trim($reason), 0, 191);
    }

    private function applyVitalSigns(Consultation $consultation, array $vitals): void
    {
        $map = [
            'weight_kg' => 'weight_kg',
            'height_m' => 'height_m',
            'bp_systolic' => 'bp_systolic',
            'bp_diastolic' => 'bp_diastolic',
            'pulse' => 'pulse',
            'respiratory_rate' => 'respiratory_rate',
            'temperature_c' => 'temperature_c',
            'oxygen_saturation' => 'oxygen_saturation',
            'glucose_mg_dl' => 'glucose_mg_dl',
        ];

        foreach ($map as $jsonKey => $dbColumn) {
            $value = $vitals[$jsonKey] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if ($consultation->{$dbColumn} === null || $consultation->{$dbColumn} == 0) {
                $consultation->{$dbColumn} = $value;
            }
        }

        // bmi puede venir del agente (calculate_imc) o calcularse aquí
        if (! empty($vitals['bmi'])) {
            $consultation->bmi = $vitals['bmi'];
        } elseif ($consultation->weight_kg && $consultation->height_m) {
            $h = (float) $consultation->height_m;
            if ($h > 0) {
                $consultation->bmi = round(((float) $consultation->weight_kg) / ($h * $h), 1);
            }
        }
    }

    private function applyPatientIndications(Consultation $consultation, ?string $indications): void
    {
        if (! $indications || trim($indications) === '') {
            return;
        }
        $current = (string) $consultation->extra_notes;
        $tag = "[Indicaciones al paciente — Dictado IA]\n" . trim($indications);
        $consultation->extra_notes = trim($current === '' ? $tag : ($current . "\n\n" . $tag));
    }

    private function applyDiagnoses(Consultation $consultation, array $diagnoses): void
    {
        if (empty($diagnoses)) {
            return;
        }
        foreach ($diagnoses as $diag) {
            $description = trim((string) ($diag['description'] ?? ''));
            if ($description === '') {
                continue;
            }

            // El microservicio manda cie11_code + cie10_code; versiones viejas mandaban cie_code.
            $cie11 = trim((string) ($diag['cie11_code'] ?? ''));
            $cie10 = trim((string) ($diag['cie10_code'] ?? ($diag['cie_code'] ?? '')));

            if ($cie11 !== '') {
                $code = $cie11;
                $codeSystem = 'icd11';
            } elseif ($cie10 !== '') {
                $code = $cie10;
                $codeSystem = 'icd10';
            } else {
                $code = 'PERSONAL';
                $codeSystem = 'custom';
            }

            // Si el código existe en medical_catalogs, ligarlo para que el módulo de
            // diagnósticos de la consulta lo trate como entrada de catálogo normal.
            $catalogId = null;
            if ($code !== 'PERSONAL') {
                $catalogId = \App\Models\MedicalCatalog::where('code', $code)
                    ->where('type', $codeSystem === 'icd11' ? 'CIE11' : 'CIE10')
                    ->value('id');
            }

            $exists = ConsultationDiagnosis::where('consultation_id', $consultation->id)
                ->where('description', $description)
                ->exists();
            if ($exists) {
                continue;
            }

            try {
                ConsultationDiagnosis::create([
                    'consultation_id' => $consultation->id,
                    'code_system' => $codeSystem,
                    'code' => $code,
                    'description' => mb_substr($description, 0, 255),
                    'is_primary' => (bool) ($diag['is_primary'] ?? false),
                    'medical_catalog_id' => $catalogId,
                ]);
            } catch (\Throwable $e) {
                // Sin el texto dictado ni el SQL con sus valores (contenido clínico): solo la consulta y el error.
                Log::warning('voice.apply_diagnosis_failed', [
                    'consultation_id' => $consultation->id,
                    'error' => \App\Domain\Clinical\Services\CadenaDeHuellas::mensaje($e),
                ]);
            }
        }
    }

    private function applyPrescriptions(Consultation $consultation, array $prescriptions): void
    {
        if (empty($prescriptions)) {
            return;
        }
        foreach ($prescriptions as $rx) {
            $medication = trim((string) ($rx['medication'] ?? ''));
            if ($medication === '') {
                continue;
            }

            $exists = ConsultationPrescription::where('consultation_id', $consultation->id)
                ->where('medication', $medication)
                ->exists();
            if ($exists) {
                continue;
            }

            $route = trim((string) ($rx['route'] ?? ''));
            $indication = trim((string) ($rx['indication'] ?? ''));
            $notesParts = array_filter([
                $route !== '' ? "Vía: {$route}" : null,
                $indication !== '' ? "Indicación: {$indication}" : null,
            ]);

            try {
                ConsultationPrescription::create([
                    'consultation_id' => $consultation->id,
                    'medication' => mb_substr($medication, 0, 255),
                    'dosage' => mb_substr((string) ($rx['dose'] ?? ''), 0, 100),
                    'frequency' => mb_substr((string) ($rx['frequency'] ?? ''), 0, 100),
                    'duration' => mb_substr((string) ($rx['duration'] ?? ''), 0, 100),
                    'notes' => implode(' · ', $notesParts) ?: null,
                ]);
            } catch (\Throwable $e) {
                // Sin el texto dictado ni el SQL con sus valores (contenido clínico): solo la consulta y el error.
                Log::warning('voice.apply_prescription_failed', [
                    'consultation_id' => $consultation->id,
                    'error' => \App\Domain\Clinical\Services\CadenaDeHuellas::mensaje($e),
                ]);
            }
        }
    }

    private function applyStudyRequests(Consultation $consultation, array $studies): void
    {
        if (empty($studies)) {
            return;
        }
        foreach ($studies as $study) {
            $name = trim((string) ($study['type'] ?? ''));
            if ($name === '') {
                continue;
            }

            $exists = ConsultationStudyOrder::where('consultation_id', $consultation->id)
                ->where('study_name', $name)
                ->exists();
            if ($exists) {
                continue;
            }

            $type = $this->guessStudyType($name);
            try {
                ConsultationStudyOrder::create([
                    'consultation_id' => $consultation->id,
                    'study_name' => mb_substr($name, 0, 255),
                    'instructions' => trim((string) ($study['rationale'] ?? '')) ?: null,
                    'type' => $type,
                ]);
            } catch (\Throwable $e) {
                // Sin el texto dictado ni el SQL con sus valores (contenido clínico): solo la consulta y el error.
                Log::warning('voice.apply_study_failed', [
                    'consultation_id' => $consultation->id,
                    'error' => \App\Domain\Clinical\Services\CadenaDeHuellas::mensaje($e),
                ]);
            }
        }
    }

    private function guessStudyType(string $name): string
    {
        // La misma lista, por palabra completa, que el resto de los caminos (antes «tacrolimus» salía Gabinete; N2).
        return \App\Domain\Clinical\Services\StudyOrderTypeNormalizer::guessFromName($name);
    }
}
