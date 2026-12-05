<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Scheduling\Actions\CreateAppointmentAction;
use App\Domain\Scheduling\DTOs\AppointmentDTO;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('create-appointment')]
#[Title('Crear Cita')]
#[Description('Crea una nueva cita para un paciente. Verifica acceso del doctor al paciente y valida que no existan traslapes de horario.')]
class CreateAppointmentTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'patient_id' => $schema->integer('ID del paciente (obligatorio)'),
            'start' => $schema->string('Fecha y hora de inicio en formato ISO 8601 o Y-m-d H:i:s (obligatorio)'),
            'end' => $schema->string('Fecha y hora de fin en formato ISO 8601 o Y-m-d H:i:s (obligatorio)'),
            'notes' => $schema->string('Notas sobre la cita (opcional)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $patientId = $request->integer('patient_id');
        $start = $request->string('start');
        $end = $request->string('end');
        $notes = $request->string('notes');

        $sanitizedInput = compact('patientId', 'start', 'end');

        try {
            if (! $patientId || empty($start) || empty($end)) {
                return Response::error('Los parámetros "patient_id", "start" y "end" son obligatorios.');
            }

            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            $patient = Patient::find($patientId);

            if (! $patient) {
                $this->audit($request, 'emr', 'create-appointment', $sanitizedInput, false, 'Paciente no encontrado', $this->elapsed($startTime));

                return Response::error('Paciente no encontrado.');
            }

            if (! $patient->isAccessibleBy($user)) {
                $this->audit($request, 'emr', 'create-appointment', $sanitizedInput, false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            // Parse and format dates
            $startFormatted = Carbon::parse($start)->format('Y-m-d H:i:s');
            $endFormatted = Carbon::parse($end)->format('Y-m-d H:i:s');

            $dto = new AppointmentDTO([
                'patient_id' => $patientId,
                'patient_name' => $patient->full_name,
                'start' => $startFormatted,
                'end' => $endFormatted,
                'notes' => $notes ?: null,
            ]);

            $appointment = app(CreateAppointmentAction::class)->execute($dto, $user->id);

            ClinicalAuditLogger::logAs($request->user(), 'appointment.created', $appointment, request(), ['via' => PatientAccessLogger::VIA_MCP, 'herramienta' => 'create-appointment', 'paciente_id' => (int) $appointment->patient_id]);

            $this->audit($request, 'emr', 'create-appointment', $sanitizedInput, true, null, $this->elapsed($startTime));

            return Response::json([
                'message' => 'Cita creada exitosamente.',
                'appointment_id' => $appointment->id,
                'patient_id' => $appointment->patient_id,
                'patient_name' => $appointment->patient_display_name,
                'start' => $appointment->start?->format('Y-m-d H:i'),
                'end' => $appointment->end?->format('Y-m-d H:i'),
                'status' => $appointment->status,
                'status_label' => $appointment->status_label,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $errors = collect($e->errors())->flatten()->implode(' ');
            $this->audit($request, 'emr', 'create-appointment', $sanitizedInput, false, $errors, $this->elapsed($startTime));

            return Response::error("Error de validación: {$errors}");
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'create-appointment', $sanitizedInput, $e, $this->elapsed($startTime), "Error creando cita");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
