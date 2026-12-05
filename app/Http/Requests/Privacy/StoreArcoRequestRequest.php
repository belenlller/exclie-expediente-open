<?php

namespace App\Http\Requests\Privacy;

use App\Models\ArcoRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreArcoRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Paciente');
    }

    public function rules(): array
    {
        return [
            'right' => ['required', Rule::in(array_keys(ArcoRequest::RIGHTS))],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'target_doctor_user_id' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Cuéntanos qué datos y qué necesitas que hagamos con ellos.',
            'description.min' => 'Describe tu solicitud con un poco más de detalle (al menos 10 caracteres).',
        ];
    }
}
