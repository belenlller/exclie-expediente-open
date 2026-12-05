<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDermatomeMarkRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La marca hereda la autorización de su evaluación.
        return $this->user()?->can('update', $this->route('mark')?->assessment) ?? false;
    }

    public function rules(): array
    {
        return [
            'side' => ['sometimes', Rule::in([
                'anterior', 'posterior', 'both',
                'left', 'right',
                'left_anterior', 'right_anterior',
                'left_posterior', 'right_posterior',
            ])],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'pain_level' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'pain_type' => ['sometimes', Rule::in([
                'urente', 'punzante', 'electrico', 'sordo', 'opresivo',
                'tirante', 'pulsante', 'lacerante', 'frio', 'hormigueo', 'otro',
            ])],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
