<?php

namespace App\Http\Requests\Privacy;

use App\Http\Requests\Privacy\Concerns\ValidatesSecurityIncidentText;
use App\Models\SecurityIncident;
use Illuminate\Foundation\Http\FormRequest;

class AddSecurityIncidentNoteRequest extends FormRequest
{
    use ValidatesSecurityIncidentText;

    public function authorize(): bool
    {
        $incident = $this->route('securityIncident');

        return $incident instanceof SecurityIncident && (bool) $this->user()?->can('update', $incident);
    }

    public function rules(): array
    {
        return ['note' => ['required', 'string', 'max:5000', $this->withoutPersonalIdentifiers()]];
    }
}
