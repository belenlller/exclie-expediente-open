<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Mcp\Concerns\ReadsToolArguments;
use App\Models\Doctor;
use App\Models\Patient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('create-consultation')]
#[Title('Crear Consulta')]
#[Description('Crea una nueva consulta médica para un paciente. Usa el patrón Action+DTO existente. Verifica acceso del doctor al paciente.')]
class CreateConsultationTool extends Tool
{
    use AuditsToolUsage;
    use ReadsToolArguments;

    public function schema(JsonSchema $schema): array
    {
        return [
            'patient_id' => $schema->integer('ID del paciente (obligatorio)'),
            'reason' => $schema->string('Motivo de consulta (obligatorio)'),
            'subjective' => $schema->string('Notas subjetivas del paciente (opcional)'),
            'objective' => $schema->string('Hallazgos objetivos del examen (opcional)'),
            'assessment' => $schema->string('Evaluación / impresión diagnóstica (opcional)'),
            'plan' => $schema->string('Plan de tratamiento (opcional)'),
            'extra_notes' => $schema->string('Notas adicionales (opcional)'),
            'visit_kind' => $schema->string('Tipo de visita: PRIMERA_VEZ o SUBSECUENTE (opcional, se auto-detecta)'),
            'pulse' => $schema->integer('Pulso en lpm (opcional)'),
            'bp_systolic' => $schema->integer('Presión sistólica en mmHg (opcional)'),
            'bp_diastolic' => $schema->integer('Presión diastólica en mmHg (opcional)'),
            'respiratory_rate' => $schema->integer('Frecuencia respiratoria en rpm (opcional)'),
            'temperature_c' => $schema->string('Temperatura en grados Celsius, ej: "36.5" (opcional)'),
            'oxygen_saturation' => $schema->integer('Saturación de oxígeno en % (opcional)'),
            'glucose_mg_dl' => $schema->integer('Glucosa en mg/dL (opcional)'),
            'weight_kg' => $schema->string('Peso en kg, ej: "70.5" (opcional)'),
            'height_m' => $schema->string('Estatura en metros, ej: "1.75" (opcional)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $patientId = $request->integer('patient_id');

        // La bitácora guarda sobre qué paciente se actuó, no el motivo de consulta (defecto del 2026-11-29).
        $sanitizedInput = [
            'patient_id' => $patientId,
        ];

        try {
            // Tope del formulario web (ConsultationStoreRequest: reason max:2000).
            $reason = $this->textArgument($request, 'reason', 2000);

            if (! $patientId || $reason === null) {
                return Response::error('Los parámetros "patient_id" y "reason" son obligatorios.');
            }

            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            // Paciente del establecimiento actual y visible para el usuario (H1, 2026-11-28). El mismo mensaje si no
            // existe o es de otro establecimiento: no revela cuál de los dos.
            $patient = Patient::visibleTo($user)->find($patientId);

            if (! $patient) {
                $this->audit($request, 'emr', 'create-consultation', $sanitizedInput, false, 'Paciente no encontrado o sin acceso', $this->elapsed($startTime));

                return Response::error('Paciente no encontrado.');
            }

            if (! $patient->isAccessibleBy($user)) {
                $this->audit($request, 'emr', 'create-consultation', $sanitizedInput, false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            // Resolve doctor_id from the doctors table
            $doctorId = Doctor::where('user_id', $user->id)->value('id');

            // Signos vitales con los rangos del formulario web, revisados antes de llegar a la base: un valor fuera de
            // rango (p. ej. la talla en centímetros) detiene la herramienta sin guardar y sin que el SQL salga a ningún
            // registro (revisión del 2026-11-29).
            $vitals = $this->vitalSignArguments($request);
            $bmi = $this->bodyMassIndex($vitals['weight_kg'], $vitals['height_m']);
            $visitKind = $this->visitKindArgument($request);

            $dto = new ConsultationDTO(
                organizationId: $user->current_organization_id ?? $patient->organization_id,
                patientId: $patientId,
                createdByUserId: $user->id,
                doctorId: $doctorId,
                serviceId: null,
                // consulted_at es hora de pared del consultorio, como en el formulario y el Residente (no UTC).
                consultedAt: orgNow()->format('Y-m-d H:i:s'),
                visitKind: $visitKind,
                clinicOrHospital: null,
                consultCharge: null,
                pulse: $vitals['pulse'],
                bpSystolic: $vitals['bp_systolic'],
                bpDiastolic: $vitals['bp_diastolic'],
                respiratoryRate: $vitals['respiratory_rate'],
                temperatureC: $vitals['temperature_c'],
                oxygenSaturation: $vitals['oxygen_saturation'],
                glucoseMgDl: $vitals['glucose_mg_dl'],
                weightKg: $vitals['weight_kg'],
                heightM: $vitals['height_m'],
                bmi: $bmi,
                reason: $reason,
                subjective: $this->textArgument($request, 'subjective'),
                objective: $this->textArgument($request, 'objective'),
                assessment: $this->textArgument($request, 'assessment'),
                plan: $this->textArgument($request, 'plan'),
                extraNotes: $this->textArgument($request, 'extra_notes'),
                reviewOfSystems: null,
                physicalExam: null,
                specialtyCode: null,
                specialtyData: null,
                specialtyVisualData: null,
                medicalNotes: null,
            );

            $consultation = app(CreateConsultationAction::class)->execute($dto);

            ClinicalAuditLogger::logAs($request->user(), 'consultation.created', $consultation, request(), ['via' => PatientAccessLogger::VIA_MCP, 'herramienta' => 'create-consultation']);

            $this->audit($request, 'emr', 'create-consultation', $sanitizedInput, true, null, $this->elapsed($startTime));

            return Response::json([
                'message' => 'Consulta creada exitosamente.',
                'consultation_id' => $consultation->id,
                'patient_id' => $consultation->patient_id,
                'consulted_at' => $consultation->consulted_at?->format('Y-m-d H:i'),
                'visit_kind' => $consultation->visit_kind,
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'create-consultation', $sanitizedInput, $e, $this->elapsed($startTime), "Error creando consulta");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
