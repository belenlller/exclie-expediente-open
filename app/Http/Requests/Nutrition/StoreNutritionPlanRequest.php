<?php

namespace App\Http\Requests\Nutrition;

use Illuminate\Foundation\Http\FormRequest;

class StoreNutritionPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'title' => ['required', 'string', 'max:180'],
            'target_kcal_daily' => ['nullable', 'numeric', 'min:0'],
            'target_macros' => ['nullable', 'array'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string'],
            'days' => ['nullable', 'array'],
            'days.*.day_date' => ['required', 'date'],
            'days.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'days.*.meals' => ['nullable', 'array'],
            'days.*.meals.*.meal_code' => ['required', 'string', 'max:40'],
            'days.*.meals.*.scheduled_time' => ['nullable', 'date_format:H:i'],
            'days.*.meals.*.items' => ['nullable', 'array'],
            'days.*.meals.*.items.*.item_type' => ['required', 'in:recipe,food'],
            'days.*.meals.*.items.*.recipe_id' => ['nullable', 'integer', 'exists:nutrition_recipes,id'],
            'days.*.meals.*.items.*.food_id' => ['nullable', 'integer', 'exists:nutrition_foods,id'],
            'days.*.meals.*.items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'days.*.meals.*.items.*.unit' => ['nullable', 'string', 'max:20'],
        ];
    }
}
