<?php

namespace App\Http\Requests\Identity;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Aplicar los datos oficiales de RENAPO a la ficha de un paciente o a la propia cuenta.
 *
 * - Paciente: quien puede modificarlo según PatientPolicy::update (acceso clínico y paciente visible).
 * - Cuenta de usuario: solo la propia.
 *
 * `fields` solo dice QUÉ campos aplicar: una lista de nombres o, por compatibilidad con la pantalla, un objeto del que
 * se toman las llaves. Los valores que mande el navegador nunca se usan; salen de la validación guardada.
 */
class ApplyRenapoDataRequest extends FormRequest
{
    /** Campos de la ficha del paciente que se pueden llenar con lo que devolvió RENAPO. */
    public const APPLICABLE_FIELDS = [
        'first_name', 'paternal_last_name', 'maternal_last_name', 'sex', 'birth_date', 'nationality',
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        if ($this->filled('patient_id')) {
            $patient = Patient::withoutGlobalScopes()->find((int) $this->input('patient_id'));
            if ($patient === null || ! $user->can('update', $patient)) {
                return false;
            }
        }

        if ($this->filled('user_id') && (int) $this->input('user_id') !== (int) $user->id) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['nullable', 'integer', 'required_without:user_id'],
            'user_id' => ['nullable', 'integer', 'required_without:patient_id'],
            'curp' => ['required', 'string', 'size:18'],
            'fields' => ['required', 'array'],
        ];
    }

    /** Nombres de campo pedidos que están en la lista blanca, en el orden de la lista. */
    public function requestedFields(): array
    {
        $fields = (array) $this->input('fields', []);
        $names = array_is_list($fields) ? $fields : array_keys($fields);

        return array_values(array_intersect(self::APPLICABLE_FIELDS, array_filter($names, 'is_string')));
    }
}
