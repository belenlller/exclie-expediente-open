<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Events\ConsultationUpdated;
use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Domain\Clinical\Services\PatientAllergyStatusService;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class UpdateConsultationAction
{
    public function __construct(
        private readonly SaveConsultationRelationshipsAction $saveRelationships,
        private readonly SaveQuestionnaireApplicationAction $saveQuestionnaireApplication,
        private readonly SyncNutritionAnthropometryAction $syncAnthropometry,
        private readonly PatientAllergyStatusService $allergyStatus,
        private readonly RecordConsultationVersionAction $recordVersion,
    ) {}

    public function execute(Consultation $consultation, ConsultationDTO $dto, ?string $editReason = null): Consultation
    {
        // Segunda barrera (H13, 2026-11-28): el titular no pasa a un médico de otro establecimiento.
        app(ConsultationAccessGuard::class)->assertCanUpdate($consultation, $dto);

        return DB::transaction(function () use ($consultation, $dto, $editReason) {
            // Snapshot del estado PREVIO antes de tocar nada (NOM-024 3.42:
            // toda edición debe permitir reconstruir estados anteriores).
            $this->recordVersion->execute($consultation, $editReason);

            // Update consultation fields (organization/patient/creator are immutable; lo vaciado se vacía, D-06)
            $attributes = $dto->toUpdateAttributes();

            // La pantalla manda la fecha sin segundos: si es el mismo minuto se conserva la guardada (D-07).
            if (isset($attributes['consulted_at'], $consultation->consulted_at)
                && Carbon::parse($attributes['consulted_at'])->format('Y-m-d H:i') === $consultation->consulted_at->format('Y-m-d H:i')) {
                unset($attributes['consulted_at']);
            }

            $consultation->update($attributes);

            // Update patient's sticky medical notes
            if ($dto->medicalNotes !== null) {
                Patient::where('id', $dto->patientId)
                    ->where('organization_id', $dto->organizationId)
                    ->update(['medical_notes' => $dto->medicalNotes]);
            }

            // Replace all relationships
            $this->saveRelationships->execute($consultation, $dto, replaceExisting: true);

            // Alergias declaradas al editar (solo si el formulario las mandó)
            if ($dto->allergyStatus !== null) {
                $patient = Patient::withoutGlobalScopes()->where('organization_id', $dto->organizationId)->find($consultation->patient_id);
                $recorded = $patient ? $this->allergyStatus->recordFromConsultation(
                    $patient, (int) $consultation->id, auth()->id(), $dto->allergyStatus, $dto->newAllergies,
                ) : null;
                if ($recorded !== null) {
                    $consultation->forceFill(['allergy_status' => $recorded])->saveQuietly();
                }
            }

            // Cuestionario clínico: re-persistir aplicación + bruto (servidor)
            if ($dto->specialtyCode === 'questionnaires' && is_array($dto->specialtyData)) {
                $this->saveQuestionnaireApplication->execute($consultation, $dto->specialtyData);
            }

            // Nutrición/Bariatría: antropometría de la especialidad → mediciones + vitales
            $this->syncAnthropometry->execute($consultation);

            ConsultationUpdated::dispatch($consultation);

            return $consultation->refresh();
        }, attempts: 3);
    }
}
