<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClientStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['Super Admin', 'Médico']) ?? false;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'office_id' => ['nullable', 'integer', 'exists:client_offices,id'],
            'staff_role' => ['required', Rule::in(['recepcionista', 'enfermero', 'auxiliar', 'administrador', 'otro'])],
            'position_title' => ['nullable', 'string', 'max:255'],
            'hired_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'Debe seleccionar un usuario.',
            'user_id.exists' => 'El usuario seleccionado no existe.',
            'staff_role.required' => 'El rol es obligatorio.',
            'staff_role.in' => 'El rol seleccionado no es válido.',
        ];
    }
}
