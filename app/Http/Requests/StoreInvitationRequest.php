<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['Médico', 'Super Admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
                Rule::unique('invitations', 'email')
                    ->where(fn ($query) => $query->where('status', 'pending')),
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'message' => ['nullable', 'string', 'max:1200'],
            'role_assigned' => ['nullable', 'in:Médico'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Ya existe una invitación pendiente para este correo.',
        ];
    }
}
