<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class NutritionFoodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'brand' => ['nullable', 'string', 'max:160'],
            'family' => ['nullable', 'string', 'max:60'],
            'synonyms' => ['nullable', 'array'],

            // Per 100g convention supported: serving_size=100, serving_unit=g.
            'serving_size' => ['nullable', 'numeric', 'min:0'],
            'serving_unit' => ['nullable', 'string', 'max:20'],

            'kcal' => ['numeric', 'min:0'],
            'protein_g' => ['numeric', 'min:0'],
            'carbs_g' => ['numeric', 'min:0'],
            'fat_g' => ['numeric', 'min:0'],
            'fiber_g' => ['numeric', 'min:0'],
            'sodium_mg' => ['numeric', 'min:0'],
            'tags' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ];
    }
}
