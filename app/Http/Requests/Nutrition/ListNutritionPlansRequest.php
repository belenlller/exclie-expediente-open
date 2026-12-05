<?php

namespace App\Http\Requests\Nutrition;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lista de planes de alimentación. Con patient_id es la pestaña de Nutrición de ese paciente (NutritionTabV2); sin él,
 * la lista de Ajustes → Dietas → Planes.
 */
class ListNutritionPlansRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
