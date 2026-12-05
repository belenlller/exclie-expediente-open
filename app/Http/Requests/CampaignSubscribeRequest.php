<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CampaignSubscribeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'  => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:campaign_subscribers,email'],
            'type'  => ['required', 'in:medico,paciente,inversionista,otro'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email'    => 'Ingresa un correo electrónico válido.',
            'email.unique'   => 'Este correo ya está registrado en la lista.',
            'type.required'  => 'Selecciona una opción.',
            'type.in'        => 'Opción no válida.',
        ];
    }
}
