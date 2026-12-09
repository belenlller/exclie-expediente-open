<?php

namespace App\Http\Requests\Identity;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validar una CURP contra RENAPO (Verificamex, de pago). La ruta ya exige acceso clínico y un límite por minuto. Si se
 * manda `patient_id`, la respuesta compara con la ficha de ese paciente (nombre, apellidos, sexo, fecha de nacimiento):
 * solo para quien puede ver al paciente. `user_id` solo puede ser el propio.
 */
class ValidateCurpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        if ($this->filled('patient_id')) {
            $patient = Patient::withoutGlobalScopes()->find((int) $this->input('patient_id'));
            if ($patient === null || ! $user->can('view', $patient)) {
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
            'curp' => ['required', 'string', 'size:18'],
            'patient_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
        ];
    }
}
