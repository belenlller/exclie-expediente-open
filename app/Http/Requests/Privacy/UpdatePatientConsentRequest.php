<?php

namespace App\Http\Requests\Privacy;

use App\Models\PatientConsent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePatientConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Paciente');
    }

    public function rules(): array
    {
        return [
            'purpose' => ['required', Rule::in(array_keys((array) config('privacy.consent_purposes')))],
            'status' => [
                'required',
                Rule::in($this->input('purpose') === 'ai'
                    ? [PatientConsent::GRANTED, PatientConsent::REVOKED, PatientConsent::OBJECTED]
                    : [PatientConsent::GRANTED, PatientConsent::REVOKED]),
            ],
        ];
    }
}
