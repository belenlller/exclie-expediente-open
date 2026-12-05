<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDermatomeMarkRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Las marcas se autorizan contra su evaluación padre.
        return $this->user()?->can('update', $this->route('assessment')) ?? false;
    }

    public function rules(): array
    {
        return [
            'dermatome_id' => ['required', 'integer', 'exists:dermatomes,id'],
            'side' => ['required', Rule::in([
                'anterior', 'posterior', 'both',
                'left', 'right',
                'left_anterior', 'right_anterior',
                'left_posterior', 'right_posterior',
            ])],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'pain_level' => ['required', 'integer', 'min:0', 'max:10'],
            'pain_type' => ['required', Rule::in([
                'urente', 'punzante', 'electrico', 'sordo', 'opresivo',
                'tirante', 'pulsante', 'lacerante', 'frio', 'hormigueo', 'otro',
            ])],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'pain_level.min' => 'El nivel de dolor debe estar entre 0 y 10.',
            'pain_level.max' => 'El nivel de dolor debe estar entre 0 y 10.',
            'color.regex' => 'El color debe ser un valor hex válido (ej. #ff0000).',
        ];
    }
}
