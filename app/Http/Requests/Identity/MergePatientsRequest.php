<?php

namespace App\Http\Requests\Identity;

use Illuminate\Foundation\Http\FormRequest;

/** Fusionar un expediente duplicado: el otro paciente, cuál se conserva y (al fusionar) la confirmación. */
class MergePatientsRequest extends FormRequest
{
    /** La titularidad de ambos expedientes la revisa MergePatientsAction (necesita los dos pacientes). */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'other' => ['required', 'integer'],
            'keep' => ['nullable', 'integer'],
            'confirm' => $this->isMethod('post') ? ['accepted'] : ['nullable'],
        ];
    }

    public function messages(): array
    {
        return ['confirm.accepted' => 'Confirma que los dos expedientes son de la misma persona.'];
    }
}
