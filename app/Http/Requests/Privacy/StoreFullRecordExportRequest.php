<?php

namespace App\Http\Requests\Privacy;

use App\Models\FullRecordExport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Pedir «Mi copia». La contraseña cifra el paquete: mínimo 12 caracteres con letras y números, y distinta a la de la
 * cuenta (si el ZIP se pierde, un ataque contra él no debe dar la contraseña de Exclie). Los campos se llaman
 * `password` y `password_confirmation` a propósito: Laravel nunca los regresa a la sesión al fallar la validación.
 */
class StoreFullRecordExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', FullRecordExport::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min((int) config('copia-completa.password_min', 12))->letters()->numbers()],
            'consent' => ['required', 'accepted'],
            // Copia por partes: qué parte se pide (la 1 si no se dice).
            'parte' => ['nullable', 'integer', 'min:1', 'max:999'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $password = (string) $this->input('password');
                $hash = (string) $this->user()?->password;
                if ($password !== '' && $hash !== '' && Hash::check($password, $hash)) {
                    $validator->errors()->add('password', 'Usa una contraseña distinta a la de tu cuenta de Exclie.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return ['password' => 'contraseña de la copia'];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Escribe la contraseña con la que se va a cifrar tu copia.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
            'consent.required' => 'Confirma que entiendes que la contraseña no se guarda.',
            'consent.accepted' => 'Confirma que entiendes que la contraseña no se guarda.',
        ];
    }
}
