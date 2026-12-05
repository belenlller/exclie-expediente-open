<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

/** Texto libre (Análisis / Dx escrito) para sugerir códigos CIE. */
class SuggestDiagnosisCodesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:4', 'max:5000'],
        ];
    }
}
