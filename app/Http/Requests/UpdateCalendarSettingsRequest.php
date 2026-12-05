<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCalendarSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'google_calendar_enabled' => 'boolean',
            'default_calendar_id' => 'nullable|string|max:255',
            'sync_appointments' => 'boolean',
            'sync_consultations' => 'boolean',
            'reminder_time' => 'in:5,10,15,30,60',
        ];
    }
}
