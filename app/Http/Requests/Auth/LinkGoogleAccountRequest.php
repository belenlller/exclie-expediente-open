<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** "Vincular tu cuenta de Google": confirma con la contraseña de Exclie. */
class LinkGoogleAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Escribe la contraseña de tu cuenta de Exclie.',
        ];
    }
}
