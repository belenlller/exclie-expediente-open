<?php

namespace App\Http\Requests\PatientPortal;

use Illuminate\Foundation\Http\FormRequest;

class ScheduleTelemedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['Médico', 'Medico', 'admin', 'Administrador', 'Super Admin']) ?? false;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'exists:patients,id'],
            'date' => ['required', 'date', 'after:today'],
            'time' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.after' => 'La fecha debe ser posterior a hoy.',
            'patient_id.exists' => 'El paciente seleccionado no existe.',
        ];
    }
}
