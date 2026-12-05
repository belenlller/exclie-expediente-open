<?php

namespace App\Domain\Clinical\DTOs;

use App\Http\Requests\Clinical\ConsultationUpdateRequest;
use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;

/**
 * DTO for creating and updating consultations.
 * Normalizes input from both ConsultationController and PatientConsultationController.
 */
final readonly class ConsultationDTO
{
    /**
     * Columnas de la consulta que una edición puede dejar vacías: nullable y capturables en pantalla (D-06).
     * No están la fecha y el tipo de visita (NOT NULL), medical_notes, que es del paciente y Edit.vue siempre manda
     * vacío, ni el médico: en blanco significa «sin cambio», nunca «quitar al titular» (N4, 2026-11-28).
     */
    private const CLEARABLE = [
        'service_id', 'clinic_or_hospital', 'consult_charge',
        'pulse', 'bp_systolic', 'bp_diastolic', 'respiratory_rate', 'temperature_c', 'oxygen_saturation',
        'glucose_mg_dl', 'weight_kg', 'height_m', 'bmi',
        'reason', 'subjective', 'objective', 'assessment', 'plan', 'extra_notes', 'review_of_systems', 'physical_exam',
        'specialty_code', 'specialty_data', 'specialty_visual_data',
    ];

    public function __construct(
        public int $organizationId,
        public int $patientId,
        public int $createdByUserId,
        public ?int $doctorId,
        public ?int $serviceId,
        public ?string $consultedAt,
        public ?string $visitKind,
        public ?string $clinicOrHospital,
        public ?float $consultCharge,

        // Vital signs
        public ?int $pulse,
        public ?int $bpSystolic,
        public ?int $bpDiastolic,
        public ?int $respiratoryRate,
        public ?float $temperatureC,
        public ?int $oxygenSaturation,
        public ?int $glucoseMgDl,
        public ?float $weightKg,
        public ?float $heightM,
        public ?float $bmi,

        // Clinical notes (SOAP)
        public ?string $reason,
        public ?string $subjective,
        public ?string $objective,
        public ?string $assessment,
        public ?string $plan,
        public ?string $extraNotes,
        public ?string $reviewOfSystems,
        public ?string $physicalExam,

        // Specialty
        public ?string $specialtyCode,
        public ?array $specialtyData,
        public ?array $specialtyVisualData,

        // Sticky patient notes
        public ?string $medicalNotes,

        // Relationships — null = clave ausente del request (no tocar hijos existentes);
        // [] = enviada vacía explícitamente (en update borra los hijos del módulo).
        public ?array $diagnoses = null,
        public ?array $prescriptions = null,
        public ?array $medicalOrders = null,
        public ?array $vaccines = null,
        public ?array $surgicalNote = null,
        public ?array $studyOrders = null,
        public ?int $appointmentId = null,

        // Alergias declaradas en la consulta: 'denied' | 'present' | null (no se tocó).
        public ?string $allergyStatus = null,
        public array $newAllergies = [],

        // Edición de órdenes (D-02): true cuando llega una sola orden sin decir cuál corrige (pantalla
        // anterior a este cambio, que solo mostraba la primera). Se corrige la primera y las demás se conservan.
        public bool $medicalOrderWithoutTarget = false,

        // Edición (D-06): columnas que llegaron presentes y vacías. Se escriben null; lo ausente no se toca.
        public array $clearedFields = [],
    ) {}

    /**
     * Build from a validated ConsultationStoreRequest.
     * $patientId is explicit because it may come from route or request body.
     */
    public static function fromRequest(
        FormRequest $request,
        int $organizationId,
        int $patientId,
    ): self {
        $v = $request->validated();
        // En edición se distingue «no vino» (no se toca) de «vino vacío» (se vacía). Laravel convierte '' en null
        // y validated() solo trae las claves que llegaron (D-06).
        $isUpdate = $request instanceof ConsultationUpdateRequest;

        // Normalize medical_order: accept single object or array of objects.
        // null = clave ausente (preservar órdenes existentes en update).
        $medicalOrders = null;
        if ($request->has('medical_order') && is_array($request->input('medical_order'))) {
            $raw = $request->input('medical_order');
            $medicalOrders = isset($raw[0]) ? $raw : [$raw];
        }

        // Una sola orden (la del editor de Edit.vue): medical_order_id dice cuál de las guardadas corrige,
        // o que es nueva si viene vacío. Sin esa clave es la pantalla anterior, que editaba la primera (D-02).
        $medicalOrderWithoutTarget = false;
        $singleOrder = $request->input('medical_order');
        if ($medicalOrders !== null && is_array($singleOrder) && ! isset($singleOrder[0])) {
            if ($request->has('medical_order_id')) {
                $medicalOrders[0]['id'] = $v['medical_order_id'] ?? null;
            } elseif (! array_key_exists('id', $medicalOrders[0])) {
                $medicalOrderWithoutTarget = true;
            }
        }

        return new self(
            organizationId: $organizationId,
            patientId: $patientId,
            createdByUserId: auth()->id(),
            // El médico de quien captura es solo el valor por omisión del alta. Al editar, en blanco es «sin cambio»:
            // ni quita al titular ni pone a quien edita (D-06, N4); doctor_id no está en CLEARABLE.
            doctorId: $isUpdate ? ($v['doctor_id'] ?? null) : ($v['doctor_id'] ?? Doctor::where('user_id', auth()->id())->value('id')),
            serviceId: $v['service_id'] ?? null,
            consultedAt: $v['consulted_at'] ?? null,
            visitKind: match (strtolower($v['visit_kind'] ?? '')) {
                'primera vez', 'primera_vez' => 'PRIMERA_VEZ',
                'subsecuente' => 'SUBSECUENTE',
                default => null,
            },
            clinicOrHospital: $v['clinic_or_hospital'] ?? null,
            consultCharge: $v['consult_charge'] ?? null,

            pulse: $v['pulse'] ?? null,
            bpSystolic: $v['bp_systolic'] ?? null,
            bpDiastolic: $v['bp_diastolic'] ?? null,
            respiratoryRate: $v['respiratory_rate'] ?? null,
            temperatureC: $v['temperature_c'] ?? null,
            oxygenSaturation: $v['oxygen_saturation'] ?? null,
            glucoseMgDl: $v['glucose_mg_dl'] ?? null,
            weightKg: $v['weight_kg'] ?? null,
            heightM: $v['height_m'] ?? null,
            bmi: $v['bmi'] ?? null,

            reason: $v['reason'] ?? null,
            subjective: $v['subjective'] ?? null,
            objective: $v['objective'] ?? null,
            assessment: $v['assessment'] ?? null,
            plan: $v['plan'] ?? null,
            extraNotes: $v['extra_notes'] ?? null,
            reviewOfSystems: $v['review_of_systems'] ?? null,
            physicalExam: $v['physical_exam'] ?? null,

            specialtyCode: $v['specialty_code'] ?? null,
            specialtyData: $v['specialty_data'] ?? null,
            specialtyVisualData: $v['specialty_visual_data'] ?? null,

            medicalNotes: $v['medical_notes'] ?? null,

            diagnoses: $v['diagnoses'] ?? null,
            prescriptions: $v['prescriptions'] ?? null,
            medicalOrders: $medicalOrders,
            vaccines: $v['vaccines'] ?? null,
            surgicalNote: $v['surgical_note'] ?? null,
            studyOrders: $v['study_orders'] ?? null,
            appointmentId: $v['appointment_id'] ?? null,
            allergyStatus: $v['allergy_status'] ?? null,
            newAllergies: array_values($v['allergies'] ?? []),
            medicalOrderWithoutTarget: $medicalOrderWithoutTarget,
            clearedFields: $isUpdate
                ? array_values(array_filter(self::CLEARABLE, fn (string $k) => array_key_exists($k, $v) && $v[$k] === null))
                : [],
        );
    }

    /**
     * Returns only the attributes that go into the consultations table (alta).
     * Sin fecha, la hora de pared del consultorio: consulted_at no lleva zona (D-07).
     */
    public function toConsultationAttributes(): array
    {
        return $this->filledAttributes() + ['consulted_at' => orgNow()->format('Y-m-d H:i:s')];
    }

    /**
     * Edición: lo que llegó con valor se escribe, lo que llegó vacío se vacía (la versión previa queda en
     * consultation_versions) y lo que no llegó no se toca. La fecha nunca toma un valor por omisión (D-06, D-07).
     */
    public function toUpdateAttributes(): array
    {
        $attributes = $this->filledAttributes();
        unset($attributes['organization_id'], $attributes['patient_id'], $attributes['created_by_user_id']);

        foreach ($this->clearedFields as $column) {
            $attributes[$column] = null;
        }

        return $attributes;
    }

    private function filledAttributes(): array
    {
        return array_filter([
            'organization_id' => $this->organizationId,
            'patient_id' => $this->patientId,
            'created_by_user_id' => $this->createdByUserId,
            'doctor_id' => $this->doctorId,
            'service_id' => $this->serviceId,
            'consulted_at' => $this->consultedAt,
            'visit_kind' => $this->visitKind,
            'clinic_or_hospital' => $this->clinicOrHospital,
            'consult_charge' => $this->consultCharge,
            'pulse' => $this->pulse,
            'bp_systolic' => $this->bpSystolic,
            'bp_diastolic' => $this->bpDiastolic,
            'respiratory_rate' => $this->respiratoryRate,
            'temperature_c' => $this->temperatureC,
            'oxygen_saturation' => $this->oxygenSaturation,
            'glucose_mg_dl' => $this->glucoseMgDl,
            'weight_kg' => $this->weightKg,
            'height_m' => $this->heightM,
            'bmi' => $this->bmi,
            'reason' => $this->reason,
            'subjective' => $this->subjective,
            'objective' => $this->objective,
            'assessment' => $this->assessment,
            'plan' => $this->plan,
            'extra_notes' => $this->extraNotes,
            'review_of_systems' => $this->reviewOfSystems,
            'physical_exam' => $this->physicalExam,
            'specialty_code' => $this->specialtyCode,
            'specialty_data' => $this->specialtyData,
            'specialty_visual_data' => $this->specialtyVisualData,
        ], fn ($v) => $v !== null);
    }
}
