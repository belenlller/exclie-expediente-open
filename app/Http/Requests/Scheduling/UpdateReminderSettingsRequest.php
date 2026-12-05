<?php

namespace App\Http\Requests\Scheduling;

use Illuminate\Foundation\Http\FormRequest;

/** Interruptor de recordatorios de la organización actual (admin o médico). */
class UpdateReminderSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->currentOrganization !== null
            && $this->user()->hasAnyRole(['Super Admin', 'Administrador', 'Médico']);
    }

    public function rules(): array
    {
        return ['enabled' => 'required|boolean'];
    }
}
