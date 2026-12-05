<?php

namespace App\Http\Requests\Privacy;

use App\Http\Requests\Privacy\Concerns\ValidatesSecurityIncidentText;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentNotice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Constancia de que una persona envió el aviso: cuándo, por qué medio, a cuántos y por qué así. Una sola vez. */
class RecordSecurityIncidentNoticeDeliveryRequest extends FormRequest
{
    use ValidatesSecurityIncidentText;

    public function authorize(): bool
    {
        $incident = $this->route('securityIncident');
        $notice = $this->route('notice');

        return $incident instanceof SecurityIncident && $notice instanceof SecurityIncidentNotice
            && (int) $notice->security_incident_id === (int) $incident->id
            && (bool) $this->user()?->can('update', $incident);
    }

    public function rules(): array
    {
        return [
            'sent_at' => ['required', 'string', $this->localDateTimeNotInFuture()],
            'channel' => ['required', Rule::in(array_keys(SecurityIncidentNotice::CHANNELS))],
            'recipients_count' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'note' => ['required', 'string', 'max:2000', $this->withoutPersonalIdentifiers()],
        ];
    }

    public function messages(): array
    {
        return ['note.required' => 'Anota quién lo envió y por qué por ese medio (sin nombres de pacientes).'];
    }
}
