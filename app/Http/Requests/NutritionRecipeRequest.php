<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class NutritionRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:180'],
            'meal_type' => ['nullable', 'string', 'max:40'],
            'tags' => ['nullable', 'array'],
            'instructions' => ['nullable', 'string'],
            'portions' => ['numeric', 'min:0.01'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.food_id' => ['required', 'integer', 'exists:nutrition_foods,id'],
            'items.*.portion_id' => ['nullable', 'integer', 'exists:nutrition_food_portions,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.grams' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
