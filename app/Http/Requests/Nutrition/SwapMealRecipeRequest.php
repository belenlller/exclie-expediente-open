<?php

namespace App\Http\Requests\Nutrition;

use Illuminate\Foundation\Http\FormRequest;

class SwapMealRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            'recipe_id' => ['required', 'integer', 'exists:nutrition_recipes,id'],
        ];
    }
}
