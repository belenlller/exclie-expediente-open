<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Mcp\Concerns\ReadsToolArguments;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\MedicalCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('add-diagnosis')]
#[Title('Agregar Diagnóstico')]
#[Description('Agrega un diagnóstico CIE-11 a una consulta existente. Valida que el código exista en el catálogo. La consulta no debe estar aprobada.')]
class AddDiagnosisTool extends Tool
{
    use AuditsToolUsage;
    use ReadsToolArguments;

    public function schema(JsonSchema $schema): array
    {
        return [
            'consultation_id' => $schema->integer('ID de la consulta (obligatorio)'),
            'code' => $schema->string('Código CIE-11 del diagnóstico (obligatorio)'),
            'description' => $schema->string('Descripción del diagnóstico (obligatorio)'),
            'is_primary' => $schema->boolean('Si es diagnóstico principal (default: false)'),
            'notes' => $schema->string('Notas adicionales sobre el diagnóstico (opcional)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $consultationId = $request->integer('consultation_id');
        $isPrimary = $request->boolean('is_primary');

        // La bitácora guarda sobre qué consulta se actuó, no el código ni la descripción del diagnóstico (2026-11-29).
        $sanitizedInput = compact('consultationId', 'isPrimary');

        try {
            // Texto simple y con el largo de cada columna (revisión del 2026-11-29): con $request->string() la
            // comprobación de obligatorios nunca fallaba y el diagnóstico se guardaba sin código ni descripción.
            $code = $this->textArgument($request, 'code', 20);
            $description = $this->textArgument($request, 'description', 255);
            $notes = $this->textArgument($request, 'notes');

            if (! $consultationId || $code === null || $description === null) {
                return Response::error('Los parámetros "consultation_id", "code" y "description" son obligatorios.');
            }

            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            $consultation = Consultation::with('patient')->find($consultationId);

            if (! $consultation) {
                $this->audit($request, 'emr', 'add-diagnosis', $sanitizedInput, false, 'Consulta no encontrada', $this->elapsed($startTime));

                return Response::error('Consulta no encontrada.');
            }

            // NOM-004: consultas aprobadas son inmutables
            if ($consultation->isApproved()) {
                $this->audit($request, 'emr', 'add-diagnosis', $sanitizedInput, false, 'Consulta aprobada - inmutable', $this->elapsed($startTime));

                return Response::error('Esta consulta ya está aprobada/firmada y no puede ser modificada (NOM-004-SSA3-2012).');
            }

            // Verify access
            if ($consultation->patient && ! $consultation->patient->isAccessibleBy($user)) {
                $this->audit($request, 'emr', 'add-diagnosis', $sanitizedInput, false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            // H5 (2026-11-28): los diagnósticos de la consulta los maneja su autor o el médico titular.
            if (! $user->can('manageDiagnoses', $consultation)) {
                $this->audit($request, 'emr', 'add-diagnosis', $sanitizedInput, false, 'No es autor ni titular', $this->elapsed($startTime));

                return Response::error('Solo el autor de la consulta o el médico titular pueden agregarle diagnósticos.');
            }

            // Validate CIE-11 code exists in the catalog
            $catalog = MedicalCatalog::where('code', $code)
                ->where('type', 'CIE11')
                ->first();

            $medicalCatalogId = $catalog?->id;
            $codeSystem = 'icd11';

            // If not found in CIE-11, try CIE-10 as fallback
            if (! $catalog) {
                $catalog = MedicalCatalog::where('code', $code)
                    ->where('type', 'CIE10')
                    ->first();

                if ($catalog) {
                    $medicalCatalogId = $catalog->id;
                    $codeSystem = 'icd10';
                }
            }

            // If is_primary, unset any existing primary diagnoses for this consultation
            if ($isPrimary) {
                ConsultationDiagnosis::where('consultation_id', $consultationId)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            $diagnosis = ConsultationDiagnosis::create([
                'consultation_id' => $consultationId,
                'code_system' => $codeSystem,
                'code' => $code,
                'description' => $description,
                'is_primary' => $isPrimary,
                'notes' => $notes ?: null,
                'medical_catalog_id' => $medicalCatalogId,
            ]);

            ClinicalAuditLogger::logAs($request->user(), 'consultation_diagnosis.created', $diagnosis, request(), ['via' => PatientAccessLogger::VIA_MCP, 'herramienta' => 'add-diagnosis', 'consulta_id' => (int) $consultation->id, 'paciente_id' => (int) $consultation->patient_id]);

            $this->audit($request, 'emr', 'add-diagnosis', $sanitizedInput, true, null, $this->elapsed($startTime));

            return Response::json([
                'message' => 'Diagnóstico agregado exitosamente.',
                'diagnosis_id' => $diagnosis->id,
                'consultation_id' => $consultationId,
                'code' => $diagnosis->code,
                'code_system' => $diagnosis->code_system,
                'description' => $diagnosis->description,
                'is_primary' => (bool) $diagnosis->is_primary,
                'catalog_validated' => $medicalCatalogId !== null,
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'add-diagnosis', $sanitizedInput, $e, $this->elapsed($startTime), "Error agregando diagnóstico");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
