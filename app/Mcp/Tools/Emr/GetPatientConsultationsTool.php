<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Services\ClinicalAiAccess;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Patient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-patient-consultations')]
#[Title('Consultas del Paciente')]
#[Description('Obtiene las consultas de un paciente con diagnósticos y recetas, ordenadas por fecha descendente. Verifica acceso del doctor.')]
#[IsReadOnly]
class GetPatientConsultationsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'patient_id' => $schema->integer('ID del paciente'),
            'limit' => $schema->integer('Cantidad máxima de consultas (default: 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $patientId = $request->integer('patient_id');
        $limit = $request->integer('limit') ?: 10;

        try {
            if (! $patientId) {
                return Response::error('El parámetro "patient_id" es obligatorio.');
            }

            $patient = Patient::find($patientId);

            if (! $patient) {
                $this->audit($request, 'emr', 'get-patient-consultations', compact('patientId', 'limit'), false, 'Paciente no encontrado', $this->elapsed($startTime));

                return Response::error('Paciente no encontrado.');
            }

            if (! $patient->isAccessibleBy($request->user())) {
                $this->audit($request, 'emr', 'get-patient-consultations', compact('patientId', 'limit'), false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            // Misma visibilidad que el expediente: sin view_all_consultations, solo las que escribió (2026-11-28).
            $ownerId = app(ClinicalAiAccess::class)->consultationOwnerFilter($patient, $request->user());

            $consultations = $patient->consultations()
                ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
                ->with(['diagnoses', 'prescriptions', 'doctor'])
                ->orderByDesc('consulted_at')
                ->limit($limit)
                ->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'consulted_at' => $c->consulted_at?->format('Y-m-d H:i'),
                    'visit_kind' => $c->visit_kind,
                    'is_approved' => (bool) $c->is_approved,
                    'doctor' => $c->doctor ? [
                        'id' => $c->doctor->id,
                        'name' => $c->doctor->name ?? null,
                    ] : null,
                    'reason' => $c->reason,
                    'subjective' => $c->subjective,
                    'objective' => $c->objective,
                    'assessment' => $c->assessment,
                    'plan' => $c->plan,
                    'extra_notes' => $c->extra_notes,
                    'vital_signs' => [
                        'pulse' => $c->pulse,
                        'bp_systolic' => $c->bp_systolic,
                        'bp_diastolic' => $c->bp_diastolic,
                        'respiratory_rate' => $c->respiratory_rate,
                        'temperature_c' => $c->temperature_c,
                        'oxygen_saturation' => $c->oxygen_saturation,
                        'glucose_mg_dl' => $c->glucose_mg_dl,
                        'weight_kg' => $c->weight_kg,
                        'height_m' => $c->height_m,
                        'bmi' => $c->bmi,
                    ],
                    'diagnoses' => $c->diagnoses->map(fn ($d) => [
                        'id' => $d->id,
                        'code' => $d->code,
                        'code_system' => $d->code_system,
                        'description' => $d->description,
                        'is_primary' => (bool) $d->is_primary,
                        'notes' => $d->notes,
                    ])->all(),
                    'prescriptions' => $c->prescriptions->map(fn ($p) => [
                        'id' => $p->id,
                        'medication' => $p->medication,
                        'dosage' => $p->dosage,
                        'frequency' => $p->frequency,
                        'duration' => $p->duration,
                        'route' => $p->route,
                        'presentation' => $p->presentation,
                        'notes' => $p->notes,
                    ])->all(),
                ]);

            PatientAccessLogger::logAs($request->user(), $patient, 'ai_read', request(), PatientAccessLogger::VIA_MCP, 'get-patient-consultations');

            $this->audit($request, 'emr', 'get-patient-consultations', compact('patientId', 'limit'), true, null, $this->elapsed($startTime));

            return Response::json([
                'patient_id' => $patientId,
                'total' => $consultations->count(),
                'consultations' => $consultations->values()->all(),
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'get-patient-consultations', compact('patientId', 'limit'), $e, $this->elapsed($startTime), "Error obteniendo consultas");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
