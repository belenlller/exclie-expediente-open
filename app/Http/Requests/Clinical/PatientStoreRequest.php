<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Identity\Services\CurpValidator;
use App\Models\Patient;
use App\Rules\ValidCurp;
use Illuminate\Foundation\Http\FormRequest;

class PatientStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    /** La CURP se valida y se guarda en mayúsculas y sin espacios. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('curp')) && trim($this->input('curp')) !== '') {
            $this->merge(['curp' => CurpValidator::normalize($this->input('curp'))]);
        }
    }

    /** CURP guardada del paciente que se edita (null en el alta): si llega igual, no se revalida (ValidCurp). */
    private function storedCurp(): ?string
    {
        $current = $this->route('patient');
        if ($current instanceof Patient) {
            return $current->curp;
        }
        if ($current === null || $current === '') {
            return null;
        }

        return Patient::withoutGlobalScopes()->whereKey($current)->value('curp');
    }

    /**
     * El índice uq_patients_org_curp (org + CURP) NO ignora soft-deleted: sin esta
     * verificación el alta con CURP repetido revienta con 500 (1062) en vez de
     * mostrar un mensaje. Los duplicados ya existentes en BD no se tocan — esto
     * solo aplica a altas/ediciones nuevas.
     */
    public function after(): array
    {
        return [
            function ($validator) {
                $curp = strtoupper(trim((string) $this->input('curp')));
                if ($curp === '' || ! $this->user()) {
                    return;
                }

                $query = \App\Models\Patient::withoutGlobalScopes()
                    ->withTrashed()
                    ->where('organization_id', $this->user()->current_organization_id)
                    ->where('curp', $curp);

                // En edición, ignorar al propio paciente.
                $current = $this->route('patient');
                if ($current) {
                    $query->where('id', '!=', is_object($current) ? $current->id : $current);
                }

                $existing = $query->first();
                if (! $existing) {
                    return;
                }

                $validator->errors()->add(
                    'curp',
                    $existing->trashed()
                        ? 'Ya existe un paciente archivado con este CURP en tu organización. Pide al administrador restaurarlo en lugar de crear uno nuevo.'
                        : 'Ya existe un paciente con este CURP en tu organización. Búscalo en el listado en lugar de darlo de alta de nuevo.',
                );
            },
        ];
    }

    public function rules(): array
    {
        return [
            // Foto de perfil
            'profile_photo' => ['nullable', 'image', 'max:2048'], // 2MB max

            // Datos personales (REQUERIDOS)
            'first_name' => ['required', 'string', 'max:100'],
            'paternal_last_name' => ['required', 'string', 'max:100'],
            'maternal_last_name' => ['nullable', 'string', 'max:100'],
            'sex' => ['required', 'in:M,F'],

            // Datos demográficos
            'birth_date' => ['nullable', 'date', 'before:today', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_state_id' => ['nullable', 'integer', 'exists:mx_states,id'],
            'nationality' => ['nullable', 'string', 'max:50'],
            'preferred_language' => ['nullable', 'string', 'max:10'],
            'deceased_date' => ['nullable', 'date', 'after:birth_date', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'is_multiple_birth' => ['nullable', 'boolean'],

            // Identificadores oficiales
            // Estructura oficial y dígito verificador (CurpValidator); sigue siendo opcional.
            'curp' => ['nullable', 'string', 'size:18', new ValidCurp($this->storedCurp())],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/'],
            'nss' => ['nullable', 'string', 'size:11', 'regex:/^[0-9]{11}$/'],
            'passport_number' => ['nullable', 'string', 'max:20'],

            // Contacto personal
            'email' => ['nullable', 'email', 'max:191'],
            'mobile_phone' => ['nullable', 'string', 'max:20'],
            'home_phone' => ['nullable', 'string', 'max:20'],

            // Contacto de emergencia
            'emergency_contact_name' => ['nullable', 'string', 'max:100'],
            'emergency_phone' => ['nullable', 'string', 'max:20'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:50'],

            // Datos sociodemográficos
            'marital_status' => ['nullable', 'string', 'max:50'],
            'blood_type' => ['nullable', 'string', 'max:5'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'education_level' => ['nullable', 'string', 'max:50'],
            'religion' => ['nullable', 'string', 'max:50'],
            'ethnic_group' => ['nullable', 'string', 'max:50'],

            // Información administrativa
            'referred_by' => ['nullable', 'string', 'max:100'],
            'affiliation' => ['nullable', 'string', 'max:100'],
            'dependency' => ['nullable', 'string', 'max:100'],
            'medical_notes' => ['nullable', 'string'],

            // Dirección
            'address_street' => ['nullable', 'string', 'max:191'],
            'address_ext_number' => ['nullable', 'string', 'max:20'],
            'address_int_number' => ['nullable', 'string', 'max:20'],
            'address_neighborhood' => ['nullable', 'string', 'max:191'],
            'address_postal_code' => ['nullable', 'string', 'size:5', 'regex:/^[0-9]{5}$/'],
            'address_state_id' => ['nullable', 'integer', 'exists:mx_states,id'],
            'address_municipality_id' => ['nullable', 'integer', 'exists:mx_municipalities,id'],
            'mx_postal_code_id' => ['nullable', 'integer', 'exists:mx_postal_codes,id'],
            'address_reference' => ['nullable', 'string', 'max:191'],
        ];
    }

    public function messages(): array
    {
        return [
            // Datos personales
            'first_name.required' => 'El nombre es obligatorio.',
            'first_name.max' => 'El nombre no puede tener más de 100 caracteres.',
            'paternal_last_name.required' => 'El apellido paterno es obligatorio.',
            'paternal_last_name.max' => 'El apellido paterno no puede tener más de 100 caracteres.',
            'maternal_last_name.max' => 'El apellido materno no puede tener más de 100 caracteres.',
            'sex.required' => 'El sexo es obligatorio.',
            'sex.in' => 'El sexo debe ser Masculino (M) o Femenino (F).',

            // Fechas
            'birth_date.date' => 'La fecha de nacimiento no es válida.',
            'birth_date.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
            'birth_date.regex' => 'La fecha de nacimiento no es válida (usa el formato AAAA-MM-DD, año de 4 dígitos).',
            'deceased_date.date' => 'La fecha de defunción no es válida.',
            'deceased_date.after' => 'La fecha de defunción debe ser posterior a la fecha de nacimiento.',
            'deceased_date.regex' => 'La fecha de defunción no es válida (usa el formato AAAA-MM-DD, año de 4 dígitos).',

            // Identificadores
            'curp.size' => 'El CURP debe tener exactamente 18 caracteres.',
            'rfc.regex' => 'El formato del RFC no es válido (ej: XAXX010101000).',
            'nss.size' => 'El NSS debe tener exactamente 11 dígitos.',
            'nss.regex' => 'El NSS solo debe contener números.',

            // Contacto
            'email.email' => 'El email no tiene un formato válido.',
            'email.max' => 'El email no puede tener más de 191 caracteres.',
            'mobile_phone.max' => 'El teléfono móvil no puede tener más de 20 caracteres.',
            'home_phone.max' => 'El teléfono de casa no puede tener más de 20 caracteres.',
            'emergency_phone.max' => 'El teléfono de emergencia no puede tener más de 20 caracteres.',

            // Dirección
            'address_postal_code.size' => 'El código postal debe tener exactamente 5 dígitos.',
            'address_postal_code.regex' => 'El código postal solo debe contener números.',
            'birth_state_id.exists' => 'El estado de nacimiento seleccionado no es válido.',
            'address_state_id.exists' => 'El estado seleccionado no es válido.',
            'address_municipality_id.exists' => 'El municipio seleccionado no es válido.',
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => 'nombre',
            'paternal_last_name' => 'apellido paterno',
            'maternal_last_name' => 'apellido materno',
            'sex' => 'sexo',
            'birth_date' => 'fecha de nacimiento',
            'birth_state_id' => 'estado de nacimiento',
            'curp' => 'CURP',
            'email' => 'email',
            'mobile_phone' => 'teléfono móvil',
            'home_phone' => 'teléfono de casa',
            'marital_status' => 'estado civil',
            'blood_type' => 'tipo de sangre',
            'occupation' => 'ocupación',
            'referred_by' => 'referido por',
            'dependency' => 'dependencia',
            'address_street' => 'calle',
            'address_ext_number' => 'número exterior',
            'address_int_number' => 'número interior',
            'address_neighborhood' => 'colonia',
            'address_postal_code' => 'código postal',
        ];
    }
}
