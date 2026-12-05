<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUserSpecialtiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'active_specialties' => ['required', 'array'],
            'active_specialties.*' => ['string', 'exists:specialties,code'],
            'default_specialty_code' => ['nullable', 'string', 'exists:specialties,code'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $default = $this->input('default_specialty_code');
            $active = $this->input('active_specialties', []);

            if ($default && ! in_array($default, $active, true)) {
                $validator->errors()->add(
                    'default_specialty_code',
                    'La especialidad por defecto debe estar en las especialidades activas.'
                );
            }
        });
    }
}
