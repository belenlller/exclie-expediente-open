<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class SynthesizeRadiologyComboRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            // Vacío = auto-selección (último MG + último US del paciente).
            'report_ids' => ['nullable', 'array', 'max:5'],
            'report_ids.*' => ['integer'],
            'clinical_info' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
