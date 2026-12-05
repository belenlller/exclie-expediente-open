<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Mcp\Concerns\ReadsToolArguments;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('create-prescription')]
#[Title('Crear Receta')]
#[Description('Agrega una receta/prescripción a una consulta existente. La consulta no debe estar aprobada.')]
class CreatePrescriptionTool extends Tool
{
    use AuditsToolUsage;
    use ReadsToolArguments;

    public function schema(JsonSchema $schema): array
    {
        return [
            'consultation_id' => $schema->integer('ID de la consulta (obligatorio)'),
            'medication' => $schema->string('Nombre del medicamento (obligatorio)'),
            'dosage' => $schema->string('Dosis, ej: "500mg" (obligatorio)'),
            'frequency' => $schema->string('Frecuencia, ej: "cada 8 horas" (obligatorio)'),
            'duration' => $schema->string('Duración, ej: "7 días" (obligatorio)'),
            'route' => $schema->string('Vía de administración: oral, IV, IM, tópica, etc. (opcional)'),
            'presentation' => $schema->string('Presentación: tableta, cápsula, jarabe, etc. (opcional)'),
            'notes' => $schema->string('Notas adicionales (opcional)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $consultationId = $request->integer('consultation_id');

        // La bitácora guarda sobre qué consulta se actuó, no el medicamento ni su indicación (defecto del 2026-11-29).
        $sanitizedInput = compact('consultationId');

        try {
            // Texto simple y con el largo de cada columna (revisión del 2026-11-29): con $request->string() la
            // comprobación de obligatorios nunca fallaba (un Stringable nunca es «empty») y la receta se guardaba con
            // dosis, frecuencia y duración vacías.
            $medication = $this->textArgument($request, 'medication', 255);
            $dosage = $this->textArgument($request, 'dosage', 500);
            $frequency = $this->textArgument($request, 'frequency', 500);
            $duration = $this->textArgument($request, 'duration', 500);

            if (! $consultationId || $medication === null || $dosage === null || $frequency === null || $duration === null) {
                return Response::error('Los parámetros "consultation_id", "medication", "dosage", "frequency" y "duration" son obligatorios.');
            }

            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            $consultation = Consultation::with('patient')->find($consultationId);

            if (! $consultation) {
                $this->audit($request, 'emr', 'create-prescription', $sanitizedInput, false, 'Consulta no encontrada', $this->elapsed($startTime));

                return Response::error('Consulta no encontrada.');
            }

            // NOM-004: consultas aprobadas son inmutables
            if ($consultation->isApproved()) {
                $this->audit($request, 'emr', 'create-prescription', $sanitizedInput, false, 'Consulta aprobada - inmutable', $this->elapsed($startTime));

                return Response::error('Esta consulta ya está aprobada/firmada y no puede ser modificada (NOM-004-SSA3-2012).');
            }

            // Verify access
            if ($consultation->patient && ! $consultation->patient->isAccessibleBy($user)) {
                $this->audit($request, 'emr', 'create-prescription', $sanitizedInput, false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            // H5 (2026-11-28): la receta es parte de la consulta: la escribe su autor o el médico titular.
            if (! $user->can('update', $consultation)) {
                $this->audit($request, 'emr', 'create-prescription', $sanitizedInput, false, 'No es autor ni titular', $this->elapsed($startTime));

                return Response::error('Solo el autor de la consulta o el médico titular pueden agregarle recetas.');
            }

            $prescription = ConsultationPrescription::create([
                'consultation_id' => $consultationId,
                'medication' => $medication,
                'dosage' => $dosage,
                'frequency' => $frequency,
                'duration' => $duration,
                'route' => $this->textArgument($request, 'route', 500),
                'presentation' => $this->textArgument($request, 'presentation', 500),
                'notes' => $this->textArgument($request, 'notes'),
            ]);

            ClinicalAuditLogger::logAs($request->user(), 'consultation_prescription.created', $prescription, request(), ['via' => PatientAccessLogger::VIA_MCP, 'herramienta' => 'create-prescription', 'consulta_id' => (int) $consultation->id, 'paciente_id' => (int) $consultation->patient_id]);

            $this->audit($request, 'emr', 'create-prescription', $sanitizedInput, true, null, $this->elapsed($startTime));

            return Response::json([
                'message' => 'Receta creada exitosamente.',
                'prescription_id' => $prescription->id,
                'consultation_id' => $consultationId,
                'medication' => $prescription->medication,
                'dosage' => $prescription->dosage,
                'frequency' => $prescription->frequency,
                'duration' => $prescription->duration,
                'route' => $prescription->route,
                'presentation' => $prescription->presentation,
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'create-prescription', $sanitizedInput, $e, $this->elapsed($startTime), "Error creando receta");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
