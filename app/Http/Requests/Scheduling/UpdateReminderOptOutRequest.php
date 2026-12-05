<?php

namespace App\Http\Requests\Scheduling;

use Illuminate\Foundation\Http\FormRequest;

/** Opt-out de recordatorios del paciente de una cita (quien administra la cita). */
class UpdateReminderOptOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        $appointment = $this->route('appointment');

        return $appointment->patient_id !== null && $this->user()->can('update', $appointment);
    }

    public function rules(): array
    {
        return ['opt_out' => 'required|boolean'];
    }
}
