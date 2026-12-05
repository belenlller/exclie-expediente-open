<?php

namespace App\Http\Requests\Scheduling;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'appointment_type_id' => [
                'nullable',
                Rule::exists('appointment_types', 'id')->where(fn ($query) => $query->where('user_id', $this->user()->id)),
            ],
            'patient_id' => 'nullable|exists:patients,id',
            'patient_name' => 'required_without:patient_id|string|max:255',
            'title' => 'nullable|string|max:255',
            'start' => 'required|date',
            'end' => 'required|date|after:start',
            'notes' => 'nullable|string',
            'color' => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'phone' => 'nullable|string|max:20',
            'phone2' => 'nullable|string|max:20',
            'referred_by' => 'nullable|string|max:255',
            'cargo' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'end.after' => 'La hora de fin debe ser posterior a la hora de inicio.',
            'patient_name.required_without' => 'Debe capturar el nombre del paciente o seleccionar uno existente.',
        ];
    }
}
