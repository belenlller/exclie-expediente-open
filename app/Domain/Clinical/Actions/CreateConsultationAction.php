<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Events\ConsultationCreated;
use App\Domain\Scheduling\Actions\LinkAppointmentToConsultationAction;
use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Domain\Clinical\Services\PatientAllergyStatusService;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\DoctorFieldHistory;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;

final class CreateConsultationAction
{
    public function __construct(
        private readonly SaveConsultationRelationshipsAction $saveRelationships,
        private readonly SaveQuestionnaireApplicationAction $saveQuestionnaireApplication,
        private readonly SyncNutritionAnthropometryAction $syncAnthropometry,
        private readonly LinkAppointmentToConsultationAction $linkAppointment,
        private readonly PatientAllergyStatusService $allergyStatus,
    ) {}

    public function execute(ConsultationDTO $dto): Consultation
    {
        // Segunda barrera (H1, 2026-11-28): el Residente y las herramientas MCP no pasan por ConsultationStoreRequest.
        app(ConsultationAccessGuard::class)->assertCanCreate($dto);

        return DB::transaction(function () use ($dto) {
            $attributes = $dto->toConsultationAttributes();

            // Auto-detect visit kind if not provided
            if (empty($attributes['visit_kind'])) {
                $attributes['visit_kind'] = $this->detectVisitKind($dto);
            }

            $consultation = Consultation::create($attributes);

            // Update patient's sticky medical notes
            $this->updatePatientMedicalNotes($dto);

            // Record field history for doctor habits
            $this->recordFieldHistory($dto);

            // Save all relationships
            $this->saveRelationships->execute($consultation, $dto);

            // Alergias declaradas → expediente del paciente, con procedencia (médico + consulta + fecha)
            $this->recordAllergies($consultation, $dto);

            // Cuestionario clínico: persistir aplicación + bruto (servidor)
            if ($dto->specialtyCode === 'questionnaires' && is_array($dto->specialtyData)) {
                $this->saveQuestionnaireApplication->execute($consultation, $dto->specialtyData);
            }

            // Nutrición/Bariatría: antropometría de la especialidad → mediciones + vitales
            $this->syncAnthropometry->execute($consultation);

            // Save uploaded photos
            $this->savePhotos($consultation, $dto);

            // Cita ↔ consulta: la cita explícita (appointment_id) o, si no viene,
            // la del mismo día / paciente / médico. La marca como atendida.
            $this->linkAppointment->execute($consultation, $dto->appointmentId);

            ConsultationCreated::dispatch($consultation);

            return $consultation;
        }, attempts: 3);
    }

    private function recordAllergies(Consultation $consultation, ConsultationDTO $dto): void
    {
        if ($dto->allergyStatus === null) {
            return;
        }

        $patient = Patient::withoutGlobalScopes()->where('organization_id', $dto->organizationId)->find($dto->patientId);
        if (! $patient) {
            return;
        }

        $recorded = $this->allergyStatus->recordFromConsultation(
            $patient, (int) $consultation->id, $dto->createdByUserId, $dto->allergyStatus, $dto->newAllergies,
        );

        if ($recorded !== null) {
            $consultation->forceFill(['allergy_status' => $recorded])->saveQuietly();
        }
    }

    private function detectVisitKind(ConsultationDTO $dto): string
    {
        $query = Consultation::query()
            ->where('patient_id', $dto->patientId)
            ->where('organization_id', $dto->organizationId);

        if ($dto->doctorId) {
            $query->where('doctor_id', $dto->doctorId);
        }

        return $query->exists() ? 'SUBSECUENTE' : 'PRIMERA_VEZ';
    }

    private function updatePatientMedicalNotes(ConsultationDTO $dto): void
    {
        if ($dto->medicalNotes === null) {
            return;
        }

        Patient::where('id', $dto->patientId)
            ->where('organization_id', $dto->organizationId)
            ->update(['medical_notes' => $dto->medicalNotes]);
    }

    private function recordFieldHistory(ConsultationDTO $dto): void
    {
        if (! empty($dto->visitKind)) {
            DoctorFieldHistory::recordUsage($dto->createdByUserId, $dto->organizationId, 'visit_kind', $dto->visitKind);
        }
        if (! empty($dto->reason)) {
            DoctorFieldHistory::recordUsage($dto->createdByUserId, $dto->organizationId, 'reason', $dto->reason);
        }
    }

    private function savePhotos(Consultation $consultation, ConsultationDTO $dto): void
    {
        // Photos are handled via request files — the controller passes them through
        // since DTO doesn't hold UploadedFile objects. This is handled in the controller.
    }
}
