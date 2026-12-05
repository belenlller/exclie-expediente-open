<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del borrador/envío del cuestionario contestado por el cuidador (sin login).
 *
 * Autorización por token (la valida el controller), no por usuario.
 * Frontera de licencia: 'recommendations' está PROHIBIDO aquí (es praxis del médico).
 */
class QuestionnaireDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'responses' => ['nullable', 'array'],
            'responses.*' => ['array'],
            'responses.*.*' => ['nullable', 'integer', 'between:0,2'],
            'start_items' => ['nullable', 'array'],
            'start_items.*' => ['integer', 'min:1'],
            'informant_name' => ['nullable', 'string', 'max:255'],
            'informant_relationship' => ['nullable', 'string', 'max:255'],
            'subject_age_years' => ['nullable', 'numeric', 'min:0', 'max:120'],

            // Frontera de licencia: nada de recomendaciones ni puntajes por esta vía.
            'recommendations' => ['prohibited'],
            'raw_scores' => ['prohibited'],
        ];
    }
}
