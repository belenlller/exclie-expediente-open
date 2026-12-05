<?php

namespace App\Http\Requests\PatientPortal;

use App\Domain\Clinical\Actions\SavePatientIntakeStepAction;
use App\Domain\Clinical\Services\PatientIntakeService;
use App\Domain\Identity\Services\CurpValidator;
use App\Rules\ValidCurp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Un paso del cuestionario de entrada del paciente ("Mi historia clínica").
 * Las reglas dependen del paso ({step} en la ruta).
 */
class SavePatientIntakeStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasRole('Paciente');
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('step') === 'personales' && $this->filled('curp')) {
            $this->merge(['curp' => CurpValidator::normalize((string) $this->input('curp'))]);
        }
    }

    public function rules(): array
    {
        return match ($this->route('step')) {
            'personales' => [
                'first_name' => ['required', 'string', 'max:100'],
                'paternal_last_name' => ['required', 'string', 'max:100'],
                'maternal_last_name' => ['nullable', 'string', 'max:100'],
                'birth_date' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
                'sex' => ['required', 'in:M,F'],
                // Misma validación que el alta del médico (CurpValidator); la ya guardada no se revalida.
                'curp' => ['nullable', 'string', 'size:18', new ValidCurp(SavePatientIntakeStepAction::resolvePatient($this->user())?->curp)],
                'mobile_phone' => ['required', 'string', 'max:20', 'regex:/^[0-9 +()\-]{8,20}$/'],
                'address_street' => ['nullable', 'string', 'max:191'],
                'address_ext_number' => ['nullable', 'string', 'max:20'],
                'address_int_number' => ['nullable', 'string', 'max:20'],
                'address_neighborhood' => ['nullable', 'string', 'max:191'],
                'address_postal_code' => ['nullable', 'regex:/^[0-9]{5}$/'],
                'address_reference' => ['nullable', 'string', 'max:191'],
                'emergency_contact_name' => ['nullable', 'string', 'max:100'],
                'emergency_phone' => ['nullable', 'string', 'max:20'],
                'emergency_contact_relationship' => ['nullable', 'string', 'max:50'],
                'blood_type' => ['nullable', Rule::in(['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'])],
            ],
            'alergias' => [
                'no_known_allergies' => ['required', 'boolean'],
                'items' => ['array', 'max:30'],
                'items.*.allergen' => ['required', 'string', 'max:100'],
                'items.*.allergy_type' => ['required', 'in:MEDICAMENTO,ALIMENTO,AMBIENTAL,LATEX,OTRO'],
                'items.*.severity' => ['required', 'in:LEVE,MODERADA,GRAVE,ANAFILAXIA'],
                'items.*.reaction_description' => ['nullable', 'string', 'max:500'],
            ],
            'patologicos', 'quirurgicos' => [
                'denied' => ['required', 'boolean'],
                'items' => ['array', 'max:40'],
                'items.*.description' => ['required', 'string', 'max:255'],
                'items.*.since_text' => ['nullable', 'string', 'max:100'],
            ],
            'heredofamiliares' => [
                'denied' => ['required', 'boolean'],
                'items' => ['array', 'max:40'],
                'items.*.condition' => ['required', 'string', 'max:150'],
                'items.*.relative' => ['nullable', 'string', 'max:60'],
            ],
            'medicamentos' => [
                'none' => ['required', 'boolean'],
                'items' => ['array', 'max:40'],
                'items.*.id' => ['nullable', 'integer'],
                'items.*.name' => ['required', 'string', 'max:150'],
                'items.*.strength' => ['nullable', 'string', 'max:60'],
                'items.*.frequency' => ['nullable', 'string', 'max:100'],
            ],
            'habitos' => [
                'tabaco' => ['required', 'in:nunca,exfumador,actual'],
                'cigarros_dia' => ['nullable', 'integer', 'min:1', 'max:100', 'required_if:tabaco,actual'],
                'alcohol' => ['required', 'in:no,ocasional,frecuente'],
                'actividad_fisica' => ['nullable', 'in:sedentario,1-2,3-4,5+'],
            ],
            'gineco' => [
                'skip' => ['nullable', 'boolean'],
                'menarca' => ['nullable', 'integer', 'min:7', 'max:25'],
                'fur' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
                'gestas' => ['nullable', 'integer', 'min:0', 'max:30'],
                'partos' => ['nullable', 'integer', 'min:0', 'max:30'],
                'cesareas' => ['nullable', 'integer', 'min:0', 'max:30'],
                'abortos' => ['nullable', 'integer', 'min:0', 'max:30'],
                'mpf' => ['nullable', 'string', 'max:100'],
            ],
            default => [],
        };
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $step = $this->route('step');

                if (! in_array($step, PatientIntakeService::STEPS, true)) {
                    $validator->errors()->add('step', 'Paso del cuestionario no válido.');

                    return;
                }

                if ($step === 'alergias' && $this->boolean('no_known_allergies') && ! empty($this->input('items'))) {
                    $validator->errors()->add('items', 'Marcaste "No tengo alergias conocidas" y también escribiste alergias. Elige una opción.');
                }

                if ($step === 'alergias' && ! $this->boolean('no_known_allergies') && empty($this->input('items'))) {
                    $validator->errors()->add('items', 'Escribe al menos una alergia o marca "No tengo alergias conocidas".');
                }

                if ($step !== 'personales' && ! $this->user()?->primaryPatientRecord()) {
                    $validator->errors()->add('step', 'Primero completa tus datos personales.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'Escribe tu nombre.',
            'paternal_last_name.required' => 'Escribe tu primer apellido.',
            'birth_date.required' => 'Indica tu fecha de nacimiento.',
            'birth_date.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
            'sex.required' => 'Indica tu sexo.',
            'curp.size' => 'La CURP debe tener 18 caracteres.',
            'mobile_phone.required' => 'Escribe tu teléfono.',
            'mobile_phone.regex' => 'Escribe un teléfono válido (solo números).',
            'address_postal_code.regex' => 'El código postal debe tener 5 números.',
            'items.*.allergen.required' => 'Escribe a qué eres alérgico.',
            'items.*.severity.required' => 'Indica qué tan fuerte fue la reacción.',
            'items.*.description.required' => 'Escribe el antecedente.',
            'items.*.condition.required' => 'Escribe la enfermedad.',
            'items.*.name.required' => 'Escribe el nombre del medicamento.',
            'tabaco.required' => 'Indica si fumas.',
            'cigarros_dia.required_if' => 'Indica cuántos cigarros al día.',
            'alcohol.required' => 'Indica si tomas bebidas alcohólicas.',
        ];
    }
}
