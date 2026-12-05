<?php

namespace App\Http\Requests\Identity;

use Illuminate\Foundation\Http\FormRequest;

/** Datos mínimos del alta para buscar posibles duplicados antes de guardar. */
class CheckPatientDuplicatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['nullable', 'string', 'max:100'],
            'paternal_last_name' => ['nullable', 'string', 'max:100'],
            'maternal_last_name' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'curp' => ['nullable', 'string', 'max:18'],
        ];
    }
}
