<?php

namespace App\Http\Requests\Privacy;

use App\Http\Requests\Privacy\Concerns\ValidatesSecurityIncidentText;
use App\Models\SecurityIncident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Decisión de si la vulneración afecta de forma significativa los derechos de los titulares (art. 19). */
class DecideSecurityIncidentSignificanceRequest extends FormRequest
{
    use ValidatesSecurityIncidentText;

    public function authorize(): bool
    {
        $incident = $this->route('securityIncident');

        return $incident instanceof SecurityIncident && (bool) $this->user()?->can('update', $incident);
    }

    public function rules(): array
    {
        return [
            'significance' => ['required', Rule::in(['yes', 'no'])],
            'factors' => ['present', 'array'],
            'factors.*' => ['string', 'distinct', Rule::in(array_keys(SecurityIncident::SIGNIFICANCE_FACTORS))],
            'reason' => ['required', 'string', 'max:5000', $this->withoutPersonalIdentifiers()],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Explica por qué: la razón queda en el registro y es lo que se revisa después.'];
    }
}
