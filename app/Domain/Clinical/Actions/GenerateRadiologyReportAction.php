<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\DTOs\GenerateRadiologyReportDTO;
use App\Domain\Clinical\Services\DicomImagePreprocessor;
use App\Domain\Clinical\Services\LocalDicomService;
use App\Domain\Clinical\Services\MedGemmaRadiologyService;
use App\Models\RadiologyReport;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerateRadiologyReportAction
{
    public function __construct(
        private DicomImagePreprocessor $preprocessor,
        private MedGemmaRadiologyService $medGemma,
        private AiUsageTracker $usageTracker,
    ) {}

    /**
     * PNG de las imágenes del estudio local ({stored_file_id} del paciente). Solo acepta un archivo
     * guardado bajo patients/{patientId}/: con el id de otro paciente no se manda nada a la IA.
     *
     * @return string[]
     */
    private function studyImages(GenerateRadiologyReportDTO $dto): array
    {
        if (! $dto->storedFileId) {
            return [];
        }

        $storedFile = StoredFile::find($dto->storedFileId);
        if (! $storedFile || ! str_starts_with((string) $storedFile->path, "patients/{$dto->patientId}/")) {
            Log::warning('Radiología IA: stored_file ajeno al paciente o inexistente', [
                'stored_file_id' => $dto->storedFileId,
                'patient_id' => $dto->patientId,
            ]);

            return [];
        }

        try {
            $series = app(LocalDicomService::class)->getStudyFilesBySeries('LOCAL-'.$storedFile->id);
        } catch (\Throwable $e) {
            Log::warning('Radiología IA: no se pudo abrir el estudio DICOM', [
                'stored_file_id' => $storedFile->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        return $this->preprocessor->preprocessStudyFiles($dto->modality, $series);
    }

    public function execute(GenerateRadiologyReportDTO $dto): RadiologyReport
    {
        // Oposición del paciente al uso de IA: ni se preprocesa ni se llama a MedGemma.
        if (! app(\App\Ai\Privacy\PatientAiGuard::class)->allows(\App\Models\Patient::find($dto->patientId))) {
            throw new \App\Domain\Clinical\Exceptions\RadiologyGenerationException(\App\Ai\Privacy\PatientAiGuard::MESSAGE);
        }

        return DB::transaction(function () use ($dto) {
            $images = [];

            try {
                // Imágenes del ZIP DICOM del estudio. Antes se buscaban en storage/app/dicom-cache/<uid>,
                // carpeta que nadie llena (el visor usa app/private/dicom-cache/<stored_file_id>/files), y el
                // panel nunca mandaba stored_file_id: MedGemma recibía solo texto e inventaba hallazgos.
                $images = $this->studyImages($dto);

                // Llamar MedGemma (sin imágenes devuelve error: la IA no interpreta lo que no ve)
                $result = $this->medGemma->generateReport(
                    modality: $dto->modality,
                    imagesPaths: $images,
                    bodyPart: $dto->bodyPart,
                    clinicalInfo: $dto->clinicalInfo,
                    patientAge: $dto->patientAge,
                    patientSex: $dto->patientSex,
                );

                // Si la IA falló, NO persistir un borrador con el error como hallazgos
                // (el médico veía "Error al generar..." dentro del reporte). Avisar y ya.
                if (! $result->success) {
                    throw new \App\Domain\Clinical\Exceptions\RadiologyGenerationException(
                        $result->error ?? 'No se pudo generar el reporte IA.',
                    );
                }

                // Crear RadiologyReport
                $report = RadiologyReport::create([
                    'organization_id' => $dto->organizationId,
                    'patient_id' => $dto->patientId,
                    'stored_file_id' => $dto->storedFileId,
                    'radiology_upload_id' => $dto->radiologyUploadId,
                    'study_instance_uid' => $dto->studyInstanceUid,
                    'generated_by' => 'ai',
                    'ai_model' => 'medgemma-1.5-4b',
                    'ai_prompt_version' => $result->promptVersion !== 'none' ? $result->promptVersion : null,
                    'status' => 'draft',
                    'modality' => $dto->modality,
                    'body_part' => $dto->bodyPart,
                    'technique_text' => $result->technique,
                    'clinical_info' => $dto->clinicalInfo,
                    'findings_text' => $result->findings,
                    'impression_text' => $result->impression,
                    'ai_raw_response' => $result->rawResponse,
                    'ai_confidence' => $result->confidence,
                ]);

                // Tracking de créditos IA — fail-safe, NUNCA bloquea entrega del reporte.
                // Solo se cobra si el reporte fue generado por IA exitosamente.
                if ($result->success && $report->generated_by === 'ai') {
                    try {
                        $user = Auth::user();
                        if ($user instanceof User) {
                            $this->usageTracker->trackFixedUsage(
                                user: $user,
                                feature: AiFeature::INTERPRETACION_IMAGEN,
                                modelSlug: 'medgemma-1.5-4b',
                                units: 1,
                                context: 'radiology_report:'.$report->id,
                            );
                        }
                    } catch (\Throwable $e) {
                        Log::warning('AiUsageTracker: no se pudo registrar consumo MedGemma', [
                            'report_id' => $report->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                return $report;
            } finally {
                // Limpiar imágenes temporales
                if (! empty($images)) {
                    $this->preprocessor->cleanup($images);
                }
            }
        }, attempts: 3);
    }
}
