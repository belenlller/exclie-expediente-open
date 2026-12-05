<?php

namespace App\Domain\Clinical\DTOs;

use App\Http\Requests\Clinical\GenerateRadiologyReportRequest;

final readonly class GenerateRadiologyReportDTO
{
    public function __construct(
        public int $organizationId,
        public int $patientId,
        public ?int $storedFileId,
        public ?int $radiologyUploadId,
        public ?string $studyInstanceUid,
        public string $modality,
        public string $bodyPart,
        public ?string $clinicalInfo,
        public ?string $patientAge,
        public ?string $patientSex,
    ) {}

    public static function fromRequest(GenerateRadiologyReportRequest $request): self
    {
        $patient = $request->route('patient');
        $user = $request->user();

        // El reporte pertenece a la org del PACIENTE (siempre existe y es válida).
        // current_organization_id del user puede apuntar a una org inexistente
        // (p. ej. super admin) y reventaba la FK radiology_reports_organization_id.
        $organizationId = (int) ($patient->organization_id ?? $user->current_organization_id);

        return new self(
            organizationId: $organizationId,
            patientId: (int) $patient->id,
            storedFileId: $request->integer('stored_file_id') ?: null,
            radiologyUploadId: $request->integer('radiology_upload_id') ?: null,
            studyInstanceUid: $request->input('study_instance_uid'),
            modality: $request->string('modality')->upper()->toString(),
            bodyPart: $request->string('body_part')->upper()->toString(),
            clinicalInfo: $request->input('clinical_info'),
            patientAge: $patient->age ? (string) $patient->age : null,
            patientSex: $patient->sex,
        );
    }
}
