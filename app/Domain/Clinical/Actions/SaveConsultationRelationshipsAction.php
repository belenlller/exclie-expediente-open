<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Services\StudyOrderTypeNormalizer;
use App\Models\Consultation;
use App\Models\DoctorFieldHistory;
use App\Models\MedicalCatalog;
use App\Models\Medication;

/**
 * Saves all child relationships for a consultation (diagnoses, prescriptions,
 * orders, vaccines, surgical note, study orders).
 *
 * Used by both CreateConsultationAction and UpdateConsultationAction.
 */
final class SaveConsultationRelationshipsAction
{
    /**
     * @param  bool  $replaceExisting  If true, force-deletes existing children before creating (for updates).
     *                                 Uses forceDelete because replacing children during editing is a normal
     *                                 operation, not a clinical deletion. The consultation-level SoftDelete
     *                                 (NOM-004) is handled separately in the controller's destroy().
     */
    public function execute(Consultation $consultation, ConsultationDTO $dto, bool $replaceExisting = false): void
    {
        $this->saveDiagnoses($consultation, $dto, $replaceExisting);
        $this->savePrescriptions($consultation, $dto, $replaceExisting);
        $this->saveMedicalOrders($consultation, $dto, $replaceExisting);
        $this->saveVaccines($consultation, $dto, $replaceExisting);
        $this->saveSurgicalNote($consultation, $dto, $replaceExisting);
        $this->saveStudyOrders($consultation, $dto, $replaceExisting);
    }

    /**
     * Save diagnoses to the unified Gen 3 table (consultation_diagnoses).
     * Resolves MedicalCatalog IDs to store code, description, and code_system.
     */
    private function saveDiagnoses(Consultation $consultation, ConsultationDTO $dto, bool $replace): void
    {
        // null = clave ausente del request: preservar los hijos existentes.
        if ($dto->diagnoses === null) {
            return;
        }

        if ($replace) {
            $consultation->diagnoses()->forceDelete();
        }

        $catalogIds = array_filter(array_column($dto->diagnoses, 'id'));
        $catalogs = $catalogIds
            ? MedicalCatalog::whereIn('id', $catalogIds)->get()->keyBy('id')
            : collect();

        foreach ($dto->diagnoses as $index => $diag) {
            $catalogId = $diag['id'] ?? null;
            $catalog = $catalogId ? ($catalogs[$catalogId] ?? null) : null;

            // 'type' from the front-end is actually the catalog type (CIE10/CIE11), not the ranking!
            // We'll rely on index === 0 to mark the first one as primary.
            $isPrimary = ($index === 0);

            if ($catalog) {
                // El texto y el código que ya traía el diagnóstico se conservan; antes cada edición los cambiaba por
                // los actuales del catálogo. Un diagnóstico recién elegido trae los del catálogo (D-18).
                $code = trim((string) ($diag['code'] ?? ''));
                $text = trim((string) ($diag['description'] ?? ''));
                $consultation->diagnoses()->create([
                    'code_system' => $this->mapCodeSystem($catalog->type),
                    'code' => $code !== '' ? $code : $catalog->code,
                    'description' => mb_substr($text !== '' ? $text : (string) $catalog->description, 0, 255),
                    'is_primary' => $isPrimary,
                    'notes' => $diag['notes'] ?? null,
                    'medical_catalog_id' => $catalog->id,
                ]);

                continue;
            }

            // Sin catálogo (ej. diagnóstico generado por dictado IA): preservar por código/descripción
            // para que no se pierda al re-guardar la consulta desde Edit.
            $description = trim((string) ($diag['description'] ?? ''));
            if ($description === '') {
                continue;
            }

            $consultation->diagnoses()->create([
                // El Residente manda code_system (icd10/icd11) y no type: se guardaba como 'custom' (D-11).
                'code_system' => in_array($diag['code_system'] ?? null, ['icd10', 'icd11', 'custom'], true)
                    ? $diag['code_system']
                    : $this->mapCodeSystem($diag['type'] ?? 'PERSONAL'),
                'code' => trim((string) ($diag['code'] ?? '')) ?: 'PERSONAL',
                'description' => mb_substr($description, 0, 255),
                'is_primary' => $isPrimary,
                'notes' => $diag['notes'] ?? null,
                'medical_catalog_id' => null,
            ]);
        }
    }

    private function mapCodeSystem(string $catalogType): string
    {
        return match ($catalogType) {
            'CIE10' => 'icd10',
            'CIE11' => 'icd11',
            'PERSONAL' => 'custom',
            default => 'icd10',
        };
    }

    private function savePrescriptions(Consultation $consultation, ConsultationDTO $dto, bool $replace): void
    {
        if ($dto->prescriptions === null) {
            return;
        }

        if ($replace) {
            $consultation->prescriptions()->forceDelete();
        }

        foreach ($dto->prescriptions as $prescription) {
            $medicationName = $prescription['medication'] ?? '';
            if (empty($medicationName)) {
                continue;
            }

            // Learn new medications
            Medication::firstOrCreate(
                ['organization_id' => $dto->organizationId, 'name' => $medicationName],
                ['generic_name' => null, 'presentation' => null, 'concentration' => null],
            );

            $consultation->prescriptions()->create([
                'medication' => $medicationName,
                'medication_id' => $prescription['medication_id'] ?? null,
                'dosage' => $prescription['dosage'] ?? null,
                'frequency' => $prescription['frequency'] ?? null,
                'duration' => $prescription['duration'] ?? null,
                'notes' => $prescription['notes'] ?? null,
                'route' => $prescription['route'] ?? null,
                'presentation' => $prescription['presentation'] ?? null,
                'controlled_group' => $this->normalizeControlledGroup($prescription['controlled_group'] ?? null),
            ]);

            // Record field history for doctor habits
            $this->recordPrescriptionHistory($dto, $prescription);
        }
    }

    private function saveMedicalOrders(Consultation $consultation, ConsultationDTO $dto, bool $replace): void
    {
        if ($dto->medicalOrders === null) {
            return;
        }

        // Edición: cada orden que llega corrige la suya (o es nueva) y las que no llegan se conservan.
        // Antes se borraban todas y se recreaba solo la que mostraba la pantalla (D-02).
        if ($replace) {
            foreach ($dto->medicalOrders as $order) {
                $this->saveEditedOrder($consultation, $order, $dto->medicalOrderWithoutTarget);
            }

            return;
        }

        foreach ($dto->medicalOrders as $order) {
            if ($this->isBlankOrder($order['content'] ?? null)) {
                continue;
            }
            // consultation_orders no tiene columna de autor (el autor vive en la consulta);
            // mandar created_by_user_id aquí se descartaba en silencio (M-007 #3-ter).
            $consultation->orders()->create([
                'type' => $order['type'] ?? 'Laboratorio',
                'content' => $order['content'],
                'notes' => $order['notes'] ?? null,
            ]);
        }
    }

    /**
     * Una orden de la pantalla de edición: corrige la orden guardada que le corresponde (solo si es de esta
     * consulta), la quita si el médico la vació (D-19) o la crea si es nueva. No toca las demás órdenes.
     */
    private function saveEditedOrder(Consultation $consultation, array $order, bool $withoutTarget): void
    {
        $target = null;
        if (! empty($order['id'])) {
            $target = $consultation->orders()->whereKey((int) $order['id'])->first();
        } elseif ($withoutTarget) {
            $target = $consultation->orders()->orderBy('id')->first();
        }

        if ($this->isBlankOrder($order['content'] ?? null)) {
            // Vaciar la orden en el editor es quitarla (borrado lógico; la versión previa queda en consultation_versions).
            $target?->delete();

            return;
        }

        $attributes = [
            'type' => $order['type'] ?? 'Laboratorio',
            'content' => $order['content'],
            'notes' => $order['notes'] ?? null,
        ];

        $target ? $target->update($attributes) : $consultation->orders()->create($attributes);
    }

    /** Vacía = sin texto visible ni imágenes; el editor deja `<p><br></p>` cuando se borra todo (D-19). */
    private function isBlankOrder(mixed $content): bool
    {
        if (! is_string($content) || trim($content) === '') {
            return true;
        }
        if (stripos($content, '<img') !== false) {
            return false;
        }

        $text = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\s\x{00A0}\x{200B}]+/u', '', $text) === '';
    }

    private function saveVaccines(Consultation $consultation, ConsultationDTO $dto, bool $replace): void
    {
        if ($dto->vaccines === null) {
            return;
        }

        if ($replace) {
            $consultation->vaccines()->forceDelete();
        }

        foreach ($dto->vaccines as $vaccine) {
            if (empty($vaccine['vaccine_name'])) {
                continue;
            }
            $consultation->vaccines()->create([
                'vaccine_name' => $vaccine['vaccine_name'],
                // dose_type es NOT NULL: sin dosis capturada se guarda vacía, no se inventa una (D-20).
                'dose_type' => $vaccine['dose_type'] ?? '',
                'application_date' => $vaccine['application_date'] ?? now(),
                'notes' => $vaccine['notes'] ?? null,
                'lot_number' => $vaccine['lot_number'] ?? null,
                'expiry_date' => $vaccine['expiry_date'] ?? null,
                'manufacturer' => $vaccine['manufacturer'] ?? null,
                'vaccine_code' => $vaccine['vaccine_code'] ?? null,
            ]);
        }
    }

    private function saveSurgicalNote(Consultation $consultation, ConsultationDTO $dto, bool $replace): void
    {
        if ($dto->surgicalNote === null) {
            return;
        }

        $data = $dto->surgicalNote;

        // Campos reales de consultation_surgical_notes (los que emite SurgicalNoteForm.vue).
        $fields = [
            'surgeon', 'anesthesiologist', 'assistants', 'diagnosis_pre_op',
            'diagnosis_post_op', 'surgery_time', 'findings', 'procedure_description',
        ];

        $payload = [];
        foreach ($fields as $field) {
            $value = $data[$field] ?? null;
            $payload[$field] = (is_string($value) && trim($value) === '') ? null : $value;
        }

        // Si todos los campos de texto están vacíos, no guardamos nota quirúrgica alguna
        $textFieldsToCheck = [
            'surgeon', 'anesthesiologist', 'assistants', 'diagnosis_pre_op',
            'diagnosis_post_op', 'findings', 'procedure_description'
        ];
        
        $hasAnyContent = false;
        foreach ($textFieldsToCheck as $tf) {
            if ($payload[$tf] !== null) {
                $hasAnyContent = true;
                break;
            }
        }
        if ($payload['surgery_time'] !== null) {
            $hasAnyContent = true;
        }

        if ($replace) {
            $consultation->surgicalNote()->forceDelete();
        }

        if (! $hasAnyContent) {
            return;
        }

        // Fallback para surgeon si por alguna razón está nulo pero hay otro contenido
        if ($payload['surgeon'] === null) {
            $doctorName = null;
            if ($consultation->doctor) {
                $doctorName = $consultation->doctor->full_name ?? $consultation->doctor->name;
            }
            if (! $doctorName) {
                $doctorName = auth()->user()->name ?? 'Médico Tratante';
            }
            $payload['surgeon'] = $doctorName;
        }

        $consultation->surgicalNote()->create($payload);
    }

    private function saveStudyOrders(Consultation $consultation, ConsultationDTO $dto, bool $replace): void
    {
        if ($dto->studyOrders === null) {
            return;
        }

        if ($replace) {
            $consultation->studyOrders()->forceDelete();
        }

        foreach ($dto->studyOrders as $order) {
            $name = trim((string) ($order['study_name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $consultation->studyOrders()->create([
                'study_name' => $order['study_name'],
                'instructions' => $order['instructions'] ?? null,
                // La columna solo acepta Laboratorio o Gabinete; el texto libre era un error 500 (D-10).
                'type' => StudyOrderTypeNormalizer::normalize($order['type'] ?? null, $name),
            ]);
        }
    }

    private function recordPrescriptionHistory(ConsultationDTO $dto, array $prescription): void
    {
        $fields = [
            'prescription_dosage' => 'dosage',
            'prescription_frequency' => 'frequency',
            'prescription_duration' => 'duration',
            'prescription_notes' => 'notes',
        ];

        foreach ($fields as $historyField => $key) {
            if (! empty($prescription[$key])) {
                DoctorFieldHistory::recordUsage(
                    $dto->createdByUserId,
                    $dto->organizationId,
                    $historyField,
                    $prescription[$key],
                );
            }
        }
    }

    private function normalizeControlledGroup(mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === 'null' || $value === 'NONE') {
            return null;
        }

        $upper = strtoupper((string) $value);

        return in_array($upper, ['I', 'II', 'III', 'IV', 'V'], true) ? $upper : null;
    }
}
