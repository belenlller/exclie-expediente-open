<?php

namespace App\Http\Requests\Privacy;

use App\Http\Requests\Privacy\Concerns\ValidatesSecurityIncidentText;
use App\Models\SecurityIncident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeSecurityIncidentStatusRequest extends FormRequest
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
            'status' => ['required', Rule::in(array_keys(SecurityIncident::STATUSES))],
            'note' => ['nullable', 'string', 'max:5000', $this->withoutPersonalIdentifiers()],
        ];
    }
}
