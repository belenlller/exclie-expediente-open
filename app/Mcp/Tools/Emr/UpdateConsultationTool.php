<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Actions\UpdateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Mcp\Concerns\ReadsToolArguments;
use App\Models\Consultation;
use App\Models\Doctor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('update-consultation')]
#[Title('Actualizar Consulta')]
#[Description('Actualiza una consulta existente que NO esté aprobada/firmada. NOM-004: consultas aprobadas son inmutables. Solo la edita su autor o el médico titular; pasadas 24 horas pide el motivo del cambio (edit_reason).')]
class UpdateConsultationTool extends Tool
{
    use AuditsToolUsage;
    use ReadsToolArguments;

    public function schema(JsonSchema $schema): array
    {
        return [
            'consultation_id' => $schema->integer('ID de la consulta a actualizar (obligatorio)'),
            'reason' => $schema->string('Motivo de consulta (opcional)'),
            'subjective' => $schema->string('Notas subjetivas (opcional)'),
            'objective' => $schema->string('Hallazgos objetivos (opcional)'),
            'assessment' => $schema->string('Evaluación diagnóstica (opcional)'),
            'plan' => $schema->string('Plan de tratamiento (opcional)'),
            'extra_notes' => $schema->string('Notas adicionales (opcional)'),
            'pulse' => $schema->integer('Pulso en lpm (opcional)'),
            'bp_systolic' => $schema->integer('Presión sistólica en mmHg (opcional)'),
            'bp_diastolic' => $schema->integer('Presión diastólica en mmHg (opcional)'),
            'respiratory_rate' => $schema->integer('Frecuencia respiratoria en rpm (opcional)'),
            'temperature_c' => $schema->string('Temperatura en grados Celsius (opcional)'),
            'oxygen_saturation' => $schema->integer('Saturación de oxígeno en % (opcional)'),
            'glucose_mg_dl' => $schema->integer('Glucosa en mg/dL (opcional)'),
            'weight_kg' => $schema->string('Peso en kg (opcional)'),
            'height_m' => $schema->string('Estatura en metros (opcional)'),
            'edit_reason' => $schema->string('Motivo del cambio: obligatorio si la consulta tiene más de 24 horas (mínimo 5 caracteres)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $consultationId = $request->integer('consultation_id');

        $sanitizedInput = ['consultation_id' => $consultationId];

        try {
            if (! $consultationId) {
                return Response::error('El parámetro "consultation_id" es obligatorio.');
            }

            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            $consultation = Consultation::with('patient')->find($consultationId);

            if (! $consultation) {
                $this->audit($request, 'emr', 'update-consultation', $sanitizedInput, false, 'Consulta no encontrada', $this->elapsed($startTime));

                return Response::error('Consulta no encontrada.');
            }

            // NOM-004: consultas aprobadas son inmutables
            if ($consultation->isApproved()) {
                $this->audit($request, 'emr', 'update-consultation', $sanitizedInput, false, 'Consulta ya aprobada - inmutable', $this->elapsed($startTime));

                return Response::error('Esta consulta ya está aprobada/firmada y no puede ser modificada (NOM-004-SSA3-2012).');
            }

            // Verify doctor has access to the patient
            if ($consultation->patient && ! $consultation->patient->isAccessibleBy($user)) {
                $this->audit($request, 'emr', 'update-consultation', $sanitizedInput, false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            // H3 (2026-11-28): misma regla que la edición normal (ConsultationController::update): edita el autor o el
            // médico titular, y pasadas 24 h el cambio lleva motivo, que queda en la versión previa y en la bitácora.
            if (! $user->can('update', $consultation)) {
                $this->audit($request, 'emr', 'update-consultation', $sanitizedInput, false, 'No es autor ni titular', $this->elapsed($startTime));

                return Response::error('Solo el autor de la consulta o el médico titular pueden editarla.');
            }

            $rawReason = $request->get('edit_reason');
            $editReason = is_string($rawReason) ? trim($rawReason) : '';
            if ($consultation->requiresEditReason() && mb_strlen($editReason) < 5) {
                $this->audit($request, 'emr', 'update-consultation', $sanitizedInput, false, 'Falta el motivo del cambio', $this->elapsed($startTime));

                return Response::error('La consulta tiene más de 24 horas: indica el motivo del cambio en "edit_reason" (mínimo 5 caracteres).');
            }
            $editReason = $editReason === '' ? null : mb_substr($editReason, 0, 1000);

            $doctorId = Doctor::where('user_id', $user->id)->value('id');

            // Build DTO with existing values as fallbacks. Lo que no se manda (o llega vacío) conserva lo guardado. Los
            // signos vitales se revisan con los rangos del formulario web antes de llegar a la base: uno que no sea
            // número o esté fuera de rango detiene la herramienta sin guardar (revisión del 2026-11-29).
            $vitals = $this->vitalSignArguments($request);
            $weightKgFloat = $vitals['weight_kg'] ?? $consultation->weight_kg;
            $heightMFloat = $vitals['height_m'] ?? $consultation->height_m;

            // El IMC se recalcula solo si esta llamada trae peso o talla; si no, se conserva el guardado.
            $bmi = ($vitals['weight_kg'] !== null || $vitals['height_m'] !== null)
                ? $this->bodyMassIndex($weightKgFloat, $heightMFloat)
                : null;

            $dto = new ConsultationDTO(
                organizationId: $consultation->organization_id,
                patientId: $consultation->patient_id,
                createdByUserId: $consultation->created_by_user_id ?? $user->id,
                // Editar no cambia al titular: la herramienta no recibe médico. Solo una consulta sin titular toma la
                // ficha de quien edita (antes se la ponía siempre, aunque la titular fuera otra).
                doctorId: $consultation->doctor_id ?? $doctorId,
                serviceId: $consultation->service_id,
                consultedAt: $consultation->consulted_at?->toDateTimeString(),
                visitKind: $consultation->visit_kind,
                clinicOrHospital: $consultation->clinic_or_hospital,
                consultCharge: $consultation->consult_charge ? (float) $consultation->consult_charge : null,
                pulse: $vitals['pulse'] ?? $consultation->pulse,
                bpSystolic: $vitals['bp_systolic'] ?? $consultation->bp_systolic,
                bpDiastolic: $vitals['bp_diastolic'] ?? $consultation->bp_diastolic,
                respiratoryRate: $vitals['respiratory_rate'] ?? $consultation->respiratory_rate,
                temperatureC: $vitals['temperature_c'] ?? $consultation->temperature_c,
                oxygenSaturation: $vitals['oxygen_saturation'] ?? $consultation->oxygen_saturation,
                glucoseMgDl: $vitals['glucose_mg_dl'] ?? $consultation->glucose_mg_dl,
                weightKg: $weightKgFloat,
                heightM: $heightMFloat,
                bmi: $bmi ?? $consultation->bmi,
                reason: $this->textArgument($request, 'reason', 2000) ?? $consultation->reason,
                subjective: $this->textArgument($request, 'subjective') ?? $consultation->subjective,
                objective: $this->textArgument($request, 'objective') ?? $consultation->objective,
                assessment: $this->textArgument($request, 'assessment') ?? $consultation->assessment,
                plan: $this->textArgument($request, 'plan') ?? $consultation->plan,
                extraNotes: $this->textArgument($request, 'extra_notes') ?? $consultation->extra_notes,
                reviewOfSystems: $consultation->review_of_systems,
                physicalExam: $consultation->physical_exam,
                specialtyCode: $consultation->specialty_code,
                specialtyData: $consultation->specialty_data,
                specialtyVisualData: $consultation->specialty_visual_data,
                medicalNotes: null,
            );

            $updated = app(UpdateConsultationAction::class)->execute($consultation, $dto, $editReason);

            // Un renglón por actualización, sin el motivo en texto libre (solo si lo hubo).
            ClinicalAuditLogger::logAs($request->user(), 'consultation.updated', $updated, request(), [
                'version' => (int) $updated->versions()->max('version'),
                'con_motivo' => trim((string) $editReason) !== '',
                'via' => PatientAccessLogger::VIA_MCP,
                'herramienta' => 'update-consultation',
            ]);

            $this->audit($request, 'emr', 'update-consultation', $sanitizedInput, true, null, $this->elapsed($startTime));

            return Response::json([
                'message' => 'Consulta actualizada exitosamente.',
                'consultation_id' => $updated->id,
                'patient_id' => $updated->patient_id,
                'consulted_at' => $updated->consulted_at?->format('Y-m-d H:i'),
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'update-consultation', $sanitizedInput, $e, $this->elapsed($startTime), "Error actualizando consulta");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
