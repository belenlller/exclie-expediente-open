<?php

namespace App\Http\Requests\Scheduling;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('appointment'));
    }

    public function rules(): array
    {
        return [
            'appointment_type_id' => [
                'nullable',
                Rule::exists('appointment_types', 'id')->where(fn ($query) => $query->where('user_id', $this->user()->id)),
            ],
            'patient_id' => 'nullable|exists:patients,id',
            'patient_name' => 'sometimes|required|string|max:255',
            'title' => 'nullable|string|max:255',
            'start' => 'sometimes|required|date',
            'end' => 'sometimes|required|date|after:start',
            'status' => [
                'sometimes',
                'required',
                Rule::in([
                    Appointment::STATUS_SCHEDULED,
                    Appointment::STATUS_CONFIRMED,
                    Appointment::STATUS_WAITING,
                    Appointment::STATUS_IN_CONSULTATION,
                    Appointment::STATUS_FINISHED,
                    Appointment::STATUS_CANCELED,
                    Appointment::STATUS_NO_SHOW,
                ]),
            ],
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
            'status.in' => 'El estado seleccionado no es válido.',
        ];
    }
}
