<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDermatomeAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('assessment')) ?? false;
    }

    public function rules(): array
    {
        return [
            'figure' => ['nullable', Rule::in(['female', 'male'])],
            'event_label' => ['sometimes', 'string', 'min:3', 'max:255'],
            'pencil_layers.strokes' => ['nullable', 'array'],
            'pencil_layers.strokes.*.color' => ['required_with:pencil_layers.strokes.*', 'string', 'max:32'],
            'snapshot_url' => ['nullable', 'string', 'max:512'],
            'snapshot_width' => ['nullable', 'integer', 'min:10', 'max:8192'],
            'snapshot_height' => ['nullable', 'integer', 'min:10', 'max:8192'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
