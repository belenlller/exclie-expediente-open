<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContactFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre'   => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'tipo'     => ['required', 'in:medico,clinica,paciente,otro'],
            'mensaje'  => ['required', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required'  => 'El nombre es obligatorio.',
            'email.required'   => 'El correo electrónico es obligatorio.',
            'email.email'      => 'Ingresa un correo electrónico válido.',
            'tipo.required'    => 'Selecciona un tipo de contacto.',
            'tipo.in'          => 'Tipo de contacto no válido.',
            'mensaje.required' => 'El mensaje es obligatorio.',
            'mensaje.max'      => 'El mensaje no puede exceder 2000 caracteres.',
        ];
    }
}
