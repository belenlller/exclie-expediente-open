<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Models\Consultation;
use App\Http\Requests\Clinical\Concerns\KeepsSpecialtyJsonAsSent;
use Illuminate\Foundation\Http\FormRequest;

class ConsultationUpdateRequest extends FormRequest
{
    use KeepsSpecialtyJsonAsSent;

    /**
     * Campos con rango o catálogo cuyo valor guardado puede quedar fuera de la regla de captura: lo escribieron
     * los importadores (códigos de especialidad, signos de 25 a 50 °C, peso hasta 999.99) o reglas anteriores.
     * Si vuelven sin cambio se aceptan con esta regla mínima; un valor nuevo pasa por la regla de captura (D-03).
     */
    private const TOLERATED_WHEN_UNCHANGED = [
        'specialty_code' => ['nullable', 'string', 'max:50'],
        'reason' => ['nullable', 'string'],
        'pulse' => ['nullable', 'numeric'],
        'bp_systolic' => ['nullable', 'numeric'],
        'bp_diastolic' => ['nullable', 'numeric'],
        'respiratory_rate' => ['nullable', 'numeric'],
        'temperature_c' => ['nullable', 'numeric'],
        'oxygen_saturation' => ['nullable', 'numeric'],
        'glucose_mg_dl' => ['nullable', 'numeric'],
        'weight_kg' => ['nullable', 'numeric'],
        'height_m' => ['nullable', 'numeric'],
        'bmi' => ['nullable', 'numeric'],
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        $consultation = $this->route('consultation');
        $guard = app(ConsultationAccessGuard::class);
        $orgId = $consultation instanceof Consultation
            ? (int) $consultation->organization_id
            : (int) ($this->user()?->current_organization_id ?? 0);

        // Las reglas de alta se ajustan ANTES de fusionarlas con las de edición.
        $rules = (new ConsultationStoreRequest)->rules();

        // Editar una consulta no puede fallar por un campo que el médico no tocó (D-03). No se normaliza nada:
        // el valor guardado vuelve igual.
        if ($consultation instanceof Consultation) {
            foreach (self::TOLERATED_WHEN_UNCHANGED as $field => $relaxed) {
                if ($this->sameAsStored($consultation, $field)) {
                    $rules[$field] = $relaxed;
                }
            }
        }

        // La fecha puede no venir (edición parcial: no se toca), pero no puede venir vacía (D-07).
        $rules['consulted_at'] = ['sometimes', 'required', 'date'];

        // Al editar se corrige una orden a la vez: Edit.vue manda un objeto y medical_order_id. Una lista no dice a qué
        // orden guardada corresponde cada elemento y las duplicaba; se rechaza (N3 de la revisión del 2026-11-28).
        $rules['medical_order'] = ['nullable', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_array($value) && $value !== [] && array_is_list($value)) {
                $fail('Al editar una consulta se corrige una orden a la vez.');
            }
        }];

        // array_merge y no `+`: las reglas de edición de patient_id, doctor_id y appointment_id tienen que REEMPLAZAR
        // a las de alta, cuyas closures usan $this->user() de un ConsultationStoreRequest sin usuario y rechazarían
        // toda edición (patientIsVisible(null) es false).
        return array_merge($rules, [
            // El paciente de una consulta no cambia al editar (UpdateConsultationAction lo descarta).
            'patient_id' => ['nullable', 'integer'],
            // El titular no pasa a un médico de otro establecimiento (H13). Si no cambia, se respeta aunque sea heredado.
            'doctor_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($guard, $consultation, $orgId): void {
                if ($consultation instanceof Consultation && (int) $value === (int) $consultation->doctor_id) {
                    return;
                }
                if (! $guard->doctorBelongsTo((int) $value, $orgId)) {
                    $fail(ConsultationAccessGuard::DOCTOR_OTHER_ORG);
                }
            }],
            'appointment_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($guard, $orgId): void {
                if (! $guard->appointmentBelongsTo((int) $value, $orgId)) {
                    $fail(ConsultationAccessGuard::APPOINTMENT_OTHER_ORG);
                }
            }],
            // Trazabilidad: pasadas 24 h, cada edición explica por qué (queda en la versión).
            'edit_reason' => [
                \Illuminate\Validation\Rule::requiredIf(fn () => $consultation instanceof \App\Models\Consultation && $consultation->requiresEditReason()),
                'nullable', 'string', 'min:5', 'max:1000',
            ],
        ]);
    }

    public function attributes(): array
    {
        return ['edit_reason' => 'motivo del cambio'] + (new ConsultationStoreRequest)->attributes();
    }

    /** ¿El valor que llega es el que ya estaba guardado? Números con tolerancia de decimales; texto sin espacios de orilla. */
    private function sameAsStored(Consultation $consultation, string $field): bool
    {
        $input = $this->input($field);
        $stored = $consultation->getRawOriginal($field);

        if ($input === null || $stored === null || is_array($input)) {
            return false;
        }

        if (is_numeric($input) && is_numeric($stored)) {
            return abs((float) $input - (float) $stored) < 0.0001;
        }

        return trim((string) $input) === trim((string) $stored);
    }
}
