<?php

namespace App\Mcp\Tools\Emr;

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

#[Name('get-patient-profile')]
#[Title('Perfil del Paciente')]
#[Description('Obtiene el perfil completo de un paciente incluyendo antecedentes, alergias y seguros. Verifica acceso del doctor.')]
#[IsReadOnly]
class GetPatientProfileTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'patient_id' => $schema->integer('ID del paciente'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $patientId = $request->integer('patient_id');

        try {
            if (! $patientId) {
                return Response::error('El parámetro "patient_id" es obligatorio.');
            }

            $patient = Patient::with(['antecedents', 'allergies', 'insurances', 'birthState', 'addressState'])->find($patientId);

            if (! $patient) {
                $this->audit($request, 'emr', 'get-patient-profile', compact('patientId'), false, 'Paciente no encontrado', $this->elapsed($startTime));

                return Response::error('Paciente no encontrado.');
            }

            if (! $patient->isAccessibleBy($request->user())) {
                $this->audit($request, 'emr', 'get-patient-profile', compact('patientId'), false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            $profile = [
                'id' => $patient->id,
                'public_id' => $patient->public_id,
                'first_name' => $patient->first_name,
                'paternal_last_name' => $patient->paternal_last_name,
                'maternal_last_name' => $patient->maternal_last_name,
                'full_name' => $patient->full_name,
                'sex' => $patient->sex,
                'birth_date' => $patient->birth_date?->format('Y-m-d'),
                'age' => $patient->age,
                'blood_type' => $patient->blood_type,
                'nationality' => $patient->nationality,
                'curp' => $patient->curp,
                'rfc' => $patient->rfc,
                'nss' => $patient->nss,
                'email' => $patient->email,
                'mobile_phone' => $patient->mobile_phone,
                'home_phone' => $patient->home_phone,
                'marital_status' => $patient->marital_status,
                'occupation' => $patient->occupation,
                'education_level' => $patient->education_level,
                'religion' => $patient->religion,
                'emergency_contact' => [
                    'name' => $patient->emergency_contact_name,
                    'phone' => $patient->emergency_phone,
                    'relationship' => $patient->emergency_contact_relationship,
                ],
                'address' => [
                    'street' => $patient->address_street,
                    'ext_number' => $patient->address_ext_number,
                    'int_number' => $patient->address_int_number,
                    'neighborhood' => $patient->address_neighborhood,
                    'postal_code' => $patient->address_postal_code,
                    'state' => $patient->addressState?->name,
                    'birth_state' => $patient->birthState?->name,
                ],
                'medical_notes' => $patient->medical_notes,
                'antecedents' => $patient->antecedents->map(fn ($a) => [
                    'id' => $a->id,
                    'type' => $a->type,
                    'description' => $a->description,
                    'notes' => $a->notes,
                    // 'patient_intake' = capturado por el paciente; null = personal clínico
                    'source' => $a->source,
                ])->all(),
                'allergies' => $patient->allergies->map(fn ($a) => [
                    'id' => $a->id,
                    'allergen' => $a->allergen,
                    'reaction' => $a->reaction,
                    'severity' => $a->severity,
                    'is_active' => $a->is_active,
                    'source' => $a->source,
                ])->all(),
                // Estado de alergias con procedencia (incluye texto de antecedentes v1 y "niega alergias")
                'allergy_status' => (function () use ($patient) {
                    $st = app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->resolve($patient);

                    return ['status' => $st['status'], 'allergens' => array_column($st['allergies'], 'allergen'), 'provenance' => $st['provenance']];
                })(),
                'intake_completed_at' => $patient->intake_completed_at?->toIso8601String(),
                'insurances' => $patient->insurances->map(fn ($i) => [
                    'id' => $i->id,
                    'company' => $i->company,
                    'policy_number' => $i->policy_number,
                    'is_active' => $i->is_active,
                ])->all(),
            ];

            PatientAccessLogger::logAs($request->user(), $patient, 'ai_read', request(), PatientAccessLogger::VIA_MCP, 'get-patient-profile');

            $this->audit($request, 'emr', 'get-patient-profile', compact('patientId'), true, null, $this->elapsed($startTime));

            return Response::json($profile);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'get-patient-profile', compact('patientId'), $e, $this->elapsed($startTime), "Error obteniendo perfil");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
