<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Models\Patient;
use App\Http\Requests\Clinical\Concerns\KeepsSpecialtyJsonAsSent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConsultationStoreRequest extends FormRequest
{
    use KeepsSpecialtyJsonAsSent;

    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            // Paciente: obligatorio salvo que venga en la ruta (PatientConsultationController). Paciente, médico y cita
            // del establecimiento actual del usuario (H1 y H13, 2026-11-28; ConsultationAccessGuard).
            'patient_id' => [Rule::requiredIf(fn () => ! $this->route('patient') instanceof Patient), 'nullable', 'integer', $this->visiblePatientRule()],
            'doctor_id' => ['nullable', 'integer', $this->doctorOfOrganizationRule()],
            'service_id' => ['nullable', 'integer', 'exists:medical_services,id'],
            'appointment_id' => ['nullable', 'integer', $this->appointmentOfOrganizationRule()],
            'consulted_at' => ['nullable', 'date'],
            'visit_kind' => ['nullable', 'string', 'max:191'],
            'clinic_or_hospital' => ['nullable', 'string', 'max:191'],
            'consult_charge' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'], // decimal(10,2)

            // Vital signs
            'pulse' => ['nullable', 'integer', 'min:0', 'max:300'],
            'bp_systolic' => ['nullable', 'integer', 'min:0', 'max:300'],
            'bp_diastolic' => ['nullable', 'integer', 'min:0', 'max:200'],
            'respiratory_rate' => ['nullable', 'integer', 'min:0', 'max:100'],
            'temperature_c' => ['nullable', 'numeric', 'min:30', 'max:45'],
            'oxygen_saturation' => ['nullable', 'integer', 'min:0', 'max:100'],
            'glucose_mg_dl' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'height_m' => ['nullable', 'numeric', 'min:0', 'max:3'],
            'bmi' => ['nullable', 'numeric', 'min:0', 'max:100'],

            // Clinical notes (SOAP)
            'reason' => ['nullable', 'string', 'max:2000'],
            'subjective' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
            'assessment' => ['nullable', 'string'],
            'plan' => ['nullable', 'string'],
            'extra_notes' => ['nullable', 'string'],
            'review_of_systems' => ['nullable', 'string'],
            'physical_exam' => ['nullable', 'string'],

            // Sticky patient notes
            'medical_notes' => ['nullable', 'string', self::fitsTextColumn()],

            // Virtual Doctor AI notes (persisted from create flow)
            'virtual_doctor_notes' => ['nullable', 'string', self::fitsTextColumn()],

            // Specialty dynamic fields
            'specialty_code' => ['nullable', 'string', Rule::in([
                'gyn', 'ob', 'gyn_ob', 'peds', 'im_cardio', 'trauma_ortho',
                'gastro', 'derm', 'ent', 'oph', 'odont', 'psych', 'uro',
                'nutrition_bariatric', 'plastic_surgery', 'neurology',
                'questionnaires',
            ])],
            'specialty_data' => ['nullable', 'array'],
            'specialty_visual_data' => ['nullable', 'array'],

            // ── Relationships ──────────────────────────────────

            // Diagnoses (many-to-many via medical_catalogs)
            'diagnoses' => ['nullable', 'array'],
            // id nullable: los diagnósticos generados por dictado IA no tienen catálogo;
            // viajan con code/description y se preservan tal cual (ver SaveConsultationRelationshipsAction).
            'diagnoses.*.id' => ['nullable', 'integer', 'exists:medical_catalogs,id'],
            'diagnoses.*.code' => ['nullable', 'string', 'max:20'], // varchar(20)
            'diagnoses.*.description' => ['nullable', 'string', 'max:255', 'required_without:diagnoses.*.id'],
            'diagnoses.*.type' => ['nullable', 'string'],
            'diagnoses.*.notes' => ['nullable', 'string', 'max:500'],

            // Prescriptions
            'prescriptions' => ['nullable', 'array'],
            'prescriptions.*.medication' => ['required', 'string', 'max:255'],
            'prescriptions.*.medication_id' => ['nullable', 'integer', 'exists:medications,id'],
            // varchar(500) desde 2026_05_25_180000: FileMaker guarda la prescripción completa en la dosis y la
            // regla de 255/100 hacía que editar esas consultas fallara (D-03).
            'prescriptions.*.dosage' => ['nullable', 'string', 'max:500'],
            'prescriptions.*.frequency' => ['nullable', 'string', 'max:500'],
            'prescriptions.*.duration' => ['nullable', 'string', 'max:500'],
            'prescriptions.*.notes' => ['nullable', 'string', self::fitsTextColumn()],
            'prescriptions.*.route' => ['nullable', 'string', 'max:500'],
            'prescriptions.*.presentation' => ['nullable', 'string', 'max:500'],
            'prescriptions.*.controlled_group' => ['nullable', 'string', 'in:I,II,III,IV,V'],

            // Alergias declaradas en la consulta (auditoría calidad 2026-10-02). Por defecto el formulario
            // manda "denied" (Niega alergias) si el paciente no tiene alergias registradas.
            'allergy_status' => ['nullable', 'string', Rule::in(['denied', 'present'])],
            'allergies' => ['nullable', 'array', 'max:20'],
            'allergies.*.allergen' => ['nullable', 'string', 'max:100'], // filas vacías se ignoran
            'allergies.*.allergy_type' => ['nullable', 'string', Rule::in(['MEDICAMENTO', 'ALIMENTO', 'AMBIENTAL', 'LATEX', 'OTRO'])],
            'allergies.*.severity' => ['nullable', 'string', Rule::in(['LEVE', 'MODERADA', 'GRAVE', 'ANAFILAXIA'])],
            'allergies.*.reaction_description' => ['nullable', 'string', 'max:500'],

            // Medical orders. En edición, medical_order_id dice cuál de las órdenes guardadas corrige el
            // editor; vacío = orden nueva. Las demás órdenes de la consulta no se tocan (D-02).
            'medical_order_id' => ['nullable', 'integer'],
            'medical_order' => ['nullable', 'array'],
            // Los cuatro tipos que acepta consultation_orders.type (enum) y ofrece MedicalOrderManager.vue.
            'medical_order.type' => ['nullable', 'string', Rule::in(['Laboratorio', 'Gabinete', 'Internamiento', 'Otro'])],
            'medical_order.content' => ['nullable', 'string'],
            'medical_order.notes' => ['nullable', 'string', self::fitsTextColumn()],

            // Vaccines
            'vaccines' => ['nullable', 'array'],
            // Longitudes de consultation_vaccines: nombre varchar(100), dosis varchar(50) NOT NULL (D-20).
            'vaccines.*.vaccine_name' => ['required', 'string', 'max:100'],
            'vaccines.*.dose_type' => ['nullable', 'string', 'max:50'],
            'vaccines.*.application_date' => ['nullable', 'date'],
            'vaccines.*.notes' => ['nullable', 'string', 'max:500'],
            'vaccines.*.lot_number' => ['nullable', 'string', 'max:100'],
            'vaccines.*.expiry_date' => ['nullable', 'date'],
            'vaccines.*.manufacturer' => ['nullable', 'string', 'max:255'],
            'vaccines.*.vaccine_code' => ['nullable', 'string', 'max:50'],

            // Surgical note — campos reales de consultation_surgical_notes / SurgicalNoteForm.vue.
            // (Las reglas anteriores validaban campos que no existen y validated() descartaba los reales.)
            'surgical_note' => ['nullable', 'array'],
            // Longitudes reales: cirujano, anestesiólogo y ayudantes varchar(191); diagnósticos varchar(255); minutos int.
            // Un texto más largo era un error 500 que tumbaba el guardado completo (D-08).
            'surgical_note.surgeon' => ['nullable', 'string', 'max:191'],
            'surgical_note.anesthesiologist' => ['nullable', 'string', 'max:191'],
            'surgical_note.assistants' => ['nullable', 'string', 'max:191'],
            'surgical_note.diagnosis_pre_op' => ['nullable', 'string', 'max:255'],
            'surgical_note.diagnosis_post_op' => ['nullable', 'string', 'max:255'],
            'surgical_note.surgery_time' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'surgical_note.findings' => ['nullable', 'string'],
            'surgical_note.procedure_description' => ['nullable', 'string'],

            // Study orders (legacy)
            'study_orders' => ['nullable', 'array'],
            'study_orders.*.study_name' => ['required', 'string', 'max:255'],
            'study_orders.*.instructions' => ['nullable', 'string', self::fitsTextColumn()],
            'study_orders.*.type' => ['nullable', 'string', 'max:100'],

            // File uploads
            'photos.*' => ['nullable', 'image', 'max:10240'],
            'files.*' => ['nullable', 'file', 'max:20480'],
        ];
    }

    /**
     * Nombres de campo en español para que el médico sepa qué corregir; :position es el renglón (1, 2...).
     */
    public function attributes(): array
    {
        return [
            'patient_id' => 'paciente',
            'doctor_id' => 'médico',
            'service_id' => 'servicio',
            'consulted_at' => 'fecha de la consulta',
            'visit_kind' => 'tipo de visita',
            'clinic_or_hospital' => 'clínica u hospital',
            'consult_charge' => 'costo de la consulta',
            'pulse' => 'frecuencia cardiaca',
            'bp_systolic' => 'presión sistólica',
            'bp_diastolic' => 'presión diastólica',
            'respiratory_rate' => 'frecuencia respiratoria',
            'temperature_c' => 'temperatura',
            'oxygen_saturation' => 'saturación de oxígeno',
            'glucose_mg_dl' => 'glucosa',
            'weight_kg' => 'peso',
            'height_m' => 'talla',
            'bmi' => 'IMC',
            'reason' => 'motivo de consulta',
            'subjective' => 'subjetivo',
            'objective' => 'objetivo',
            'assessment' => 'análisis',
            'plan' => 'plan',
            'extra_notes' => 'notas adicionales',
            'review_of_systems' => 'revisión por sistemas',
            'physical_exam' => 'examen físico',
            'medical_notes' => 'notas del paciente',
            'virtual_doctor_notes' => 'notas del Médico Virtual',
            'specialty_code' => 'tipo de consulta (especialidad)',
            'diagnoses.*.code' => 'código del diagnóstico :position',
            'diagnoses.*.description' => 'descripción del diagnóstico :position',
            'diagnoses.*.notes' => 'notas del diagnóstico :position',
            'prescriptions.*.medication' => 'medicamento :position',
            'prescriptions.*.dosage' => 'dosis del medicamento :position',
            'prescriptions.*.frequency' => 'frecuencia del medicamento :position',
            'prescriptions.*.duration' => 'duración del medicamento :position',
            'prescriptions.*.notes' => 'indicaciones del medicamento :position',
            'prescriptions.*.route' => 'vía del medicamento :position',
            'prescriptions.*.presentation' => 'presentación del medicamento :position',
            'prescriptions.*.controlled_group' => 'grupo de medicamento controlado :position',
            'medical_order.type' => 'tipo de orden',
            'medical_order.content' => 'contenido de la orden',
            'medical_order.notes' => 'notas de la orden',
            'vaccines.*.vaccine_name' => 'nombre de la vacuna :position',
            'vaccines.*.dose_type' => 'dosis de la vacuna :position',
            'vaccines.*.application_date' => 'fecha de aplicación de la vacuna :position',
            'vaccines.*.notes' => 'notas de la vacuna :position',
            'vaccines.*.lot_number' => 'lote de la vacuna :position',
            'vaccines.*.expiry_date' => 'caducidad de la vacuna :position',
            'vaccines.*.manufacturer' => 'fabricante de la vacuna :position',
            'vaccines.*.vaccine_code' => 'código de la vacuna :position',
            'surgical_note.surgeon' => 'cirujano',
            'surgical_note.anesthesiologist' => 'anestesiólogo',
            'surgical_note.assistants' => 'ayudantes',
            'surgical_note.diagnosis_pre_op' => 'diagnóstico preoperatorio',
            'surgical_note.diagnosis_post_op' => 'diagnóstico posoperatorio',
            'surgical_note.surgery_time' => 'tiempo quirúrgico',
            'surgical_note.findings' => 'hallazgos',
            'surgical_note.procedure_description' => 'descripción del procedimiento',
            'study_orders.*.study_name' => 'estudio :position',
            'study_orders.*.instructions' => 'indicaciones del estudio :position',
            'study_orders.*.type' => 'tipo del estudio :position',
            'allergies.*.allergen' => 'alérgeno :position',
            'allergies.*.reaction_description' => 'reacción a la alergia :position',
        ];
    }

    /**
     * Columna TEXT de MariaDB: 65,535 bytes. `max` cuenta caracteres y uno con acento ocupa dos bytes, así que
     * se mide en bytes; antes un texto más largo era un error 500 sin mensaje (D-08).
     */
    public static function fitsTextColumn(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value) && strlen($value) > 65535) {
                $fail('El texto de :attribute es demasiado largo para guardarse; recórtalo.');
            }
        };
    }

    public function messages(): array
    {
        return [
            'patient_id.required' => ConsultationAccessGuard::PATIENT_REQUIRED,
        ];
    }

    /**
     * El mismo mensaje si el paciente no existe o no es visible: no revela si existe en otro establecimiento.
     */
    protected function visiblePatientRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! app(ConsultationAccessGuard::class)->patientIsVisible($this->user(), (int) $value)) {
                $fail(ConsultationAccessGuard::PATIENT_NOT_VISIBLE);
            }
        };
    }

    protected function doctorOfOrganizationRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $orgId = (int) ($this->user()?->current_organization_id ?? 0);
            if (! app(ConsultationAccessGuard::class)->doctorBelongsTo((int) $value, $orgId)) {
                $fail(ConsultationAccessGuard::DOCTOR_OTHER_ORG);
            }
        };
    }

    protected function appointmentOfOrganizationRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $orgId = (int) ($this->user()?->current_organization_id ?? 0);
            if (! app(ConsultationAccessGuard::class)->appointmentBelongsTo((int) $value, $orgId)) {
                $fail(ConsultationAccessGuard::APPOINTMENT_OTHER_ORG);
            }
        };
    }
}
