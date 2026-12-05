<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules;

/**
 * Alta con correo y contraseña. Exige elegir perfil (médico/paciente) y aceptar
 * aviso de privacidad y condiciones (LFPDPPP) antes de crear la cuenta.
 */
class RegisterUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'perfil' => mb_strtolower(trim((string) $this->input('perfil'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'perfil' => ['required', 'in:medico,paciente'],
            'name' => ['required', 'string', 'max:255'],
            // unique contra la tabla completa (incluye cuentas dadas de baja:
            // el índice UNIQUE de MySQL no ignora soft-deleted).
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'acepta_aviso' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'perfil.required' => 'Elige si usarás Exclie como médico o como paciente.',
            'perfil.in' => 'Elige si usarás Exclie como médico o como paciente.',
            'email.unique' => 'Ya existe una cuenta con este correo. Inicia sesión o recupera tu contraseña.',
            'acepta_aviso.accepted' => 'Debes aceptar el aviso de privacidad y las condiciones del servicio.',
        ];
    }
}
