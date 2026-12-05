<?php

namespace App\Http\Requests\Nutrition;

use Illuminate\Foundation\Http\FormRequest;

class GenerateAiRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'food_ids' => ['nullable', 'array'],
            'food_ids.*' => ['integer'],
            'meal_type' => ['nullable', 'string', 'in:desayuno,colacion1,comida,colacion2,cena,post-entreno'],
        ];
    }
}
