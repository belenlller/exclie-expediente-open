<?php

namespace App\Http\Requests\PatientPortal;

use Illuminate\Foundation\Http\FormRequest;

class PatientSelfUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user || ! $user->hasRole('Paciente')) {
            return false;
        }

        return $user->primaryPatientRecord($user->current_organization_id ?? null) !== null
            || $user->primaryPatientRecord() !== null;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'paternal_last_name' => ['required', 'string', 'max:100'],
            'maternal_last_name' => ['nullable', 'string', 'max:100'],
            'sex' => ['required', 'in:M,F'],
            'birth_date' => ['nullable', 'date', 'before:today', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_state_id' => ['nullable', 'integer', 'exists:mx_states,id'],
            'nationality' => ['nullable', 'string', 'max:50'],

            'curp' => ['nullable', 'string', 'size:18', 'regex:/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/'],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/'],
            'nss' => ['nullable', 'string', 'size:11', 'regex:/^[0-9]{11}$/'],
            'passport_number' => ['nullable', 'string', 'max:20'],

            'email' => ['nullable', 'email', 'max:191'],
            'mobile_phone' => ['nullable', 'string', 'max:20'],
            'home_phone' => ['nullable', 'string', 'max:20'],

            'emergency_contact_name' => ['nullable', 'string', 'max:100'],
            'emergency_phone' => ['nullable', 'string', 'max:20'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:50'],

            'marital_status' => ['nullable', 'string', 'max:50'],
            'blood_type' => ['nullable', 'string', 'max:5'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'education_level' => ['nullable', 'string', 'max:50'],
            'religion' => ['nullable', 'string', 'max:50'],

            'address_street' => ['nullable', 'string', 'max:191'],
            'address_ext_number' => ['nullable', 'string', 'max:20'],
            'address_int_number' => ['nullable', 'string', 'max:20'],
            'address_neighborhood' => ['nullable', 'string', 'max:191'],
            'address_postal_code' => ['nullable', 'string', 'size:5', 'regex:/^[0-9]{5}$/'],
            'address_state_id' => ['nullable', 'integer', 'exists:mx_states,id'],
            'address_reference' => ['nullable', 'string', 'max:191'],

            'referred_by' => ['nullable', 'string', 'max:100'],
            'affiliation' => ['nullable', 'string', 'max:100'],
            'dependency' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'El nombre es obligatorio.',
            'paternal_last_name.required' => 'El apellido paterno es obligatorio.',
            'sex.required' => 'El sexo es obligatorio.',
            'sex.in' => 'El sexo debe ser Masculino (M) o Femenino (F).',
            'birth_date.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
            'birth_date.regex' => 'La fecha de nacimiento no es válida (usa el formato AAAA-MM-DD, año de 4 dígitos).',
            'curp.size' => 'El CURP debe tener exactamente 18 caracteres.',
            'curp.regex' => 'El formato del CURP no es válido.',
            'rfc.regex' => 'El formato del RFC no es válido.',
            'nss.regex' => 'El NSS solo debe contener números.',
            'email.email' => 'El email no tiene un formato válido.',
            'address_postal_code.regex' => 'El código postal solo debe contener números.',
        ];
    }
}
