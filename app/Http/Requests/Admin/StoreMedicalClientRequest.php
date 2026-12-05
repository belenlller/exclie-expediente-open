<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicalClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Super Admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'display_name' => ['required', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'rfc' => ['nullable', 'string', 'max:13', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email_contact' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'logo_path' => ['nullable', 'string', 'max:500'],
            'plan' => ['required', Rule::in(['free', 'basic', 'professional', 'enterprise'])],
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended', 'trial'])],
            'trial_ends_at' => ['nullable', 'date'],
            'subscription_starts_at' => ['nullable', 'date'],
            'subscription_ends_at' => ['nullable', 'date', 'after_or_equal:subscription_starts_at'],
            'monthly_rate' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'settings' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rfc.regex' => 'El RFC debe tener formato mexicano válido (ej. XAXX010101000).',
            'display_name.required' => 'El nombre del cliente es obligatorio.',
            'user_id.exists' => 'El usuario seleccionado no existe.',
            'organization_id.exists' => 'La organización seleccionada no existe.',
        ];
    }
}
