<?php

namespace App\Http\Requests;

use App\Domain\Identity\Services\CurpValidator;
use App\Models\User;
use App\Rules\ValidCurp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'professional_title' => ['nullable', 'string', 'max:10'],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Professional name fields
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name_paternal' => ['nullable', 'string', 'max:100'],
            'last_name_maternal' => ['nullable', 'string', 'max:100'],
            // Professional identification
            'rfc' => ['nullable', 'string', 'max:13'],
            // CURP del médico = CURPPRESTADOR (var 3 GIIS-B015, export SINBA M-005).
            'curp' => ['nullable', 'string', 'size:18', new ValidCurp($this->user()?->curp)],
            'professional_license' => ['nullable', 'string', 'max:50'],
            'specialty_license' => ['nullable', 'string', 'max:50'],
            'specialty' => ['nullable', 'string', 'max:100'],
            'institution' => ['nullable', 'string', 'max:255'],
            // Horario de consultorio — define el rango visible de la agenda
            'office_hours_start' => ['nullable', 'date_format:H:i,H:i:s'],
            'office_hours_end' => [
                'nullable',
                'date_format:H:i,H:i:s',
                Rule::when($this->filled('office_hours_start'), ['after:office_hours_start']),
            ],
            // Contact information
            'consultory_address' => ['nullable', 'string'],
            'consultory_phone' => ['nullable', 'string', 'max:20'],
            'mobile_phone' => ['nullable', 'string', 'max:20'],
            // Banking information
            'bank_name' => ['nullable', 'string', 'max:100'],
            'clabe' => ['nullable', 'string', 'max:18'],
            // Legal/Administrative fields for insurance reports
            'ssa_registry' => ['nullable', 'string', 'max:50'],
            'university' => ['nullable', 'string', 'max:255'],
            'professional_statement' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Los selects de horario mandan '' cuando el médico limpia el campo;
     * normalizamos a null para que `nullable` aplique en vez de `date_format`.
     */
    protected function prepareForValidation(): void
    {
        foreach (['office_hours_start', 'office_hours_end'] as $field) {
            if ($this->has($field) && $this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }

        if ($this->has('curp')) {
            $curp = CurpValidator::normalize((string) $this->input('curp'));
            $this->merge(['curp' => $curp === '' ? null : $curp]);
        }
    }

    public function messages(): array
    {
        return [
            'office_hours_start.date_format' => 'La hora de apertura del consultorio no es válida.',
            'office_hours_end.date_format' => 'La hora de cierre del consultorio no es válida.',
            'office_hours_end.after' => 'La hora de cierre debe ser posterior a la de apertura.',
            'curp.size' => 'La CURP debe tener 18 caracteres.',
        ];
    }
}
