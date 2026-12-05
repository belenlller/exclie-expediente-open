<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ConsultationResource - Filtro de Privacidad para Vista Médico vs Paciente
 *
 * MÉDICO: Ve TODO (SOAP completo, notas privadas, análisis clínico)
 * PACIENTE: Ve solo datos relevantes para su salud personal
 */
class ConsultationResource extends JsonResource
{
    /**
     * Audiencia explícita. null = por rol, y el rol Paciente PREVALECE: un usuario Médico+Paciente que mira su
     * propio portal ve la vista de paciente (fuga de SOAP por doble rol, 2026-10-19). Solo una vista de médico
     * explícita (asDoctor) recibe el SOAP.
     */
    private ?bool $asPatient = null;

    public function asPatient(bool $asPatient = true): static
    {
        $this->asPatient = $asPatient;

        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        // Si no hay usuario autenticado, retornar null (seguridad)
        if (! $user) {
            return [];
        }

        // Determinar si es médico o paciente
        $isPatient = $this->asPatient ?? $this->isPatient($user);
        $isDoctor = ! $isPatient && $this->isDoctor($user);

        // Datos comunes (visibles para ambos roles)
        $commonData = [
            'id' => $this->id,
            'consulted_at' => $this->consulted_at?->format('Y-m-d H:i:s'),
            'visit_kind' => $this->visit_kind,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];

        // Si es médico: retornar datos COMPLETOS
        if ($isDoctor) {
            return array_merge($commonData, [
                // Datos del paciente (resumen)
                'patient' => [
                    'id' => $this->patient?->id,
                    'full_name' => $this->patient?->full_name ?? 'N/A',
                    'age' => $this->patient?->age,
                    'sex' => $this->patient?->sex,
                ],

                // SOAP completo (confidencial)
                'subjective' => $this->subjective,
                'objective' => $this->objective,
                'assessment' => $this->assessment,
                'plan' => $this->plan,

                // Notas privadas del médico
                'extra_notes' => $this->extra_notes,
                'review_of_systems' => $this->review_of_systems,
                'physical_exam' => $this->physical_exam,
                'reason' => $this->reason,

                // Signos vitales completos
                'vital_signs' => [
                    'pulse' => $this->pulse,
                    'bp_systolic' => $this->bp_systolic,
                    'bp_diastolic' => $this->bp_diastolic,
                    'respiratory_rate' => $this->respiratory_rate,
                    'temperature_c' => $this->temperature_c,
                    'oxygen_saturation' => $this->oxygen_saturation,
                    'glucose_mg_dl' => $this->glucose_mg_dl,
                    'weight_kg' => $this->weight_kg,
                    'height_m' => $this->height_m,
                    'bmi' => $this->bmi,
                ],

                // Diagnósticos (Gen 3 unified)
                'diagnoses' => $this->whenLoaded('diagnoses'),

                // Prescripciones y órdenes
                'prescriptions' => $this->whenLoaded('prescriptions'),
                'study_orders' => $this->whenLoaded('studyOrders'),
                'orders' => $this->whenLoaded('orders'),
                'surgical_notes' => $this->whenLoaded('surgicalNotes'),
                'vaccines' => $this->whenLoaded('vaccines'),

                // Archivos clínicos
                'files' => $this->whenLoaded('files'),
                'images' => $this->whenLoaded('images'),

                // Información administrativa
                'clinic_or_hospital' => $this->clinic_or_hospital,
                'consult_charge' => $this->consult_charge,
                'is_invoiced' => $this->is_invoiced,
                'invoice_number' => $this->invoice_number,
            ]);
        }

        // Si es paciente: retornar datos FILTRADOS (solo su salud personal)
        if ($isPatient) {
            // Verificar que este paciente corresponde al usuario
            if (! $this->belongsToPatient($user)) {
                return ['error' => 'Unauthorized'];
            }

            return array_merge($commonData, [
                // Información del paciente (para mostrar en el encabezado)
                'patient' => [
                    'id' => $this->patient?->id,
                    'full_name' => $this->patient?->full_name ?? 'N/A',
                    'email' => $this->patient?->email,
                    'age' => $this->patient?->age,
                    'sex' => $this->patient?->sex,
                ],

                // Información básica administrativa: el paciente puede reimprimir
                // los datos de su consulta (servicio contratado y costo).
                'service' => $this->service?->name,
                'consult_charge' => $this->consult_charge,
                'clinic_or_hospital' => $this->clinic_or_hospital,

                // Información del médico
                'doctor' => [
                    'user' => [
                        'name' => $this->doctor?->user?->name ?? 'Médico',
                    ],
                    'specialty' => $this->doctor?->specialty ?? 'General',
                ],

                // Signos vitales (datos de salud relevantes)
                'vital_signs' => [
                    'weight_kg' => $this->weight_kg,
                    'height_m' => $this->height_m,
                    'bmi' => $this->bmi,
                    'temperature_c' => $this->temperature_c,
                    'pulse' => $this->pulse,
                    'glucose_mg_dl' => $this->glucose_mg_dl, // Agregar glucosa tambien
                    'bp_systolic' => $this->bp_systolic,
                    'bp_diastolic' => $this->bp_diastolic,
                    'oxygen_saturation' => $this->oxygen_saturation,
                ],

                // Diagnósticos: Solo nombres/códigos CIE-10 (sin notas clínicas)
                'diagnoses' => $this->getPatientVisibleDiagnoses(),

                // Prescripciones: Solo medicamentos indicados
                'prescriptions' => $this->whenLoaded('prescriptions', function () {
                    return $this->prescriptions->map(fn ($prescription) => [
                        'medication' => $prescription->medication_name ?? (is_object($prescription->medication) ? $prescription->medication->name : $prescription->medication),
                        'dosage' => $prescription->dosage,
                        'frequency' => $prescription->frequency,
                        'duration' => $prescription->duration,
                        // La columna de las indicaciones es `notes` (no existe `instructions`).
                        'instructions' => $prescription->notes,
                    ]);
                }),

                // Solicitudes de estudios. Columnas reales de consultation_study_orders: study_name, instructions y
                // type (no existen study_type, description ni status: el paciente veía «—»). Las claves no cambian.
                'lab_requests' => $this->whenLoaded('studyOrders', function () {
                    return $this->studyOrders->map(fn ($order) => [
                        'study_type' => $order->study_name,
                        'description' => $order->instructions,
                        'type' => $order->type,
                        'requested_at' => $order->created_at?->format('Y-m-d'),
                        'status' => null,
                    ]);
                }),

                // Resultados de laboratorio subidos por el paciente
                'patient_uploads' => $this->whenLoaded('clinicalResults', function () {
                    return $this->clinicalResults
                        ->where('uploaded_by_patient', true)
                        ->map(fn ($result) => [
                            'id' => $result->id,
                            'file_name' => $result->file_name,
                            'file_url' => $result->file_url,
                            'uploaded_at' => $result->created_at?->format('Y-m-d H:i:s'),
                        ]);
                }),

                // Órdenes / indicaciones de módulos clínicos avanzados
                'orders' => $this->whenLoaded('orders', function () {
                    return $this->orders->map(fn ($order) => [
                        'id' => $order->id,
                        'type' => $order->type,
                        'content' => $order->content,
                        'notes' => $order->notes,
                        'created_at' => $order->created_at?->format('Y-m-d'),
                    ]);
                }),

                // Vacunas aplicadas: el paciente necesita la trazabilidad COFEPRIS
                // (lote, caducidad, fabricante) para su cartilla.
                'vaccines' => $this->whenLoaded('vaccines', function () {
                    return $this->vaccines->map(fn ($vaccine) => [
                        'id' => $vaccine->id,
                        'vaccine_name' => $vaccine->vaccine_name,
                        'dose_type' => $vaccine->dose_type,
                        'application_date' => $vaccine->application_date?->format('Y-m-d'),
                        'lot_number' => $vaccine->lot_number,
                        'expiry_date' => $vaccine->expiry_date?->format('Y-m-d'),
                        'manufacturer' => $vaccine->manufacturer,
                        'vaccine_code' => $vaccine->vaccine_code,
                        'notes' => $vaccine->notes,
                    ]);
                }),

                // Antecedentes clínicos del paciente (son SUS datos: LFPDPPP
                // derecho de acceso). Se leen de la relación ya cargada.
                'antecedents' => $this->when(
                    $this->patient?->relationLoaded('antecedents'),
                    fn () => $this->patient->antecedents->map(fn ($a) => [
                        'id' => $a->id,
                        'antecedent_type' => $a->antecedent_type,
                        'description' => $a->description,
                        'is_denied' => (bool) $a->is_denied,
                        'since_date' => $a->since_date?->format('Y-m-d'),
                        'since_text' => $a->since_text,
                    ])->values()
                ),

                // DATOS EXCLUIDOS para pacientes (propósito didáctico):
                // - subjective (notas del médico sobre síntomas)
                // - objective (hallazgos de exploración)
                // - assessment (análisis médico)
                // - plan (estrategia de tratamiento)
                // - extra_notes (notas privadas)
                // - review_of_systems (interrogatorio completo)
                // - physical_exam (exploración física detallada)
            ]);
        }

        // Rol no reconocido
        return ['error' => 'Invalid role'];
    }

    /**
     * Determinar si el usuario es médico
     */
    private function isDoctor($user): bool
    {
        return $user->hasRole(['Médico', 'Super Admin', 'Administrador']);
    }

    /**
     * Determinar si el usuario es paciente
     */
    private function isPatient($user): bool
    {
        return $user->hasRole('Paciente');
    }

    /**
     * Verificar que la consulta pertenece al paciente autenticado
     */
    private function belongsToPatient($user): bool
    {
        // Un médico que abre la vista de paciente de su propio paciente (asPatient explícito) no es dueño del
        // expediente; el controlador ya validó su acceso.
        if ($this->asPatient === true && ! $this->isPatient($user)) {
            return true;
        }

        return $user->patientRecords()->whereKey($this->patient_id)->exists();
    }

    /**
     * Obtener diagnósticos visibles para el paciente
     * Solo códigos y nombres, sin detalles clínicos
     */
    private function getPatientVisibleDiagnoses(): array
    {
        $diagnoses = [];

        if ($this->relationLoaded('diagnoses')) {
            foreach ($this->diagnoses as $diagnosis) {
                $typeLabel = match ($diagnosis->code_system) {
                    'icd10' => 'CIE-10',
                    'icd11' => 'CIE-11',
                    'custom' => 'Personalizado',
                    default => $diagnosis->code_system,
                };

                $diagnoses[] = [
                    'code' => $diagnosis->code_system === 'custom' ? 'PERSONAL' : $diagnosis->code,
                    'name' => $diagnosis->description,
                    'type' => $typeLabel,
                    // Claves que espera V2/Consultations/Show.vue (página
                    // compartida médico/paciente): sin esto el tab de
                    // Diagnósticos del portal pinta el chip sin descripción.
                    'description' => $diagnosis->description,
                    'code_system' => $diagnosis->code_system,
                    'is_primary' => (bool) $diagnosis->is_primary,
                ];
            }
        }

        return $diagnoses;
    }

    /**
     * Additional meta data for the resource
     */
    public function with(Request $request): array
    {
        $user = $request->user();

        return [
            'meta' => [
                'view_mode' => $this->isDoctor($user) ? 'medical_record' : 'patient_health_summary',
                'privacy_level' => $this->isDoctor($user) ? 'full' : 'limited',
                'access_role' => $this->isDoctor($user) ? 'medical_staff' : 'patient',
            ],
        ];
    }
}
