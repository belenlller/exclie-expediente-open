<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDermatomeAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Crear evaluación: se autoriza contra el paciente o la consulta de la ruta.
        $patient = $this->route('patient')
            ?? $this->route('consultation')?->patient;

        return $patient !== null
            && ($this->user()?->can('create', [\App\Models\DermatomeAssessment::class, $patient]) ?? false);
    }

    public function rules(): array
    {
        return [
            'figure' => ['nullable', Rule::in(['female', 'male'])],
            'event_label' => ['required', 'string', 'min:3', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            // Anclar la evaluación a una consulta es OPCIONAL.
            'consultation_id' => ['nullable', 'integer', 'exists:consultations,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'event_label.required' => 'El motivo del assessment es obligatorio (ej. "Exploración inicial", "Post-imagen RM lumbar").',
            'event_label.min' => 'El motivo debe tener al menos 3 caracteres.',
            'figure.in' => 'La figura debe ser "female" o "male".',
        ];
    }
}
