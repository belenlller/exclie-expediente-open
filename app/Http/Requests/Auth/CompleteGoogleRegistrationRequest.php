<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** Paso "¿Cómo usarás Exclie?" tras entrar con Google con un correo nuevo. */
class CompleteGoogleRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['perfil' => mb_strtolower(trim((string) $this->input('perfil')))]);
    }

    public function rules(): array
    {
        return [
            'perfil' => ['required', 'in:medico,paciente'],
            'acepta_aviso' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'perfil.required' => 'Elige si usarás Exclie como médico o como paciente.',
            'perfil.in' => 'Elige si usarás Exclie como médico o como paciente.',
            'acepta_aviso.accepted' => 'Debes aceptar el aviso de privacidad y las condiciones del servicio.',
        ];
    }
}
