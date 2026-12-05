<?php

namespace App\Http\Requests\Privacy;

use App\Http\Requests\Privacy\Concerns\ValidatesSecurityIncidentText;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentNotice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Generar un aviso. Al establecimiento: uno por establecimiento afectado. A pacientes: de un establecimiento afectado
 * (lo envía el establecimiento, responsable del expediente) o sin establecimiento (lo envía Exclie, responsable de la
 * cuenta y el portal).
 */
class GenerateSecurityIncidentNoticeRequest extends FormRequest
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
            'audience' => ['required', Rule::in(array_keys(SecurityIncidentNotice::AUDIENCES))],
            'organization_id' => ['nullable', 'required_if:audience,establishment', 'integer'],
            'contact' => ['required', 'string', 'max:160', $this->withoutPersonalIdentifiers()],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            /** @var SecurityIncident $incident */
            $incident = $this->route('securityIncident');
            $orgId = $this->input('organization_id');
            if ($orgId !== null && $orgId !== '' && ! $incident->establishments()->where('organization_id', (int) $orgId)->exists()) {
                $v->errors()->add('organization_id', 'Ese establecimiento no está entre los afectados por esta vulneración.');
            }
            if ($this->input('audience') === 'patient') {
                foreach (['holder_summary' => 'el resumen para los titulares', 'holder_recommendations' => 'las recomendaciones para los titulares'] as $field => $label) {
                    if (trim((string) $incident->{$field}) === '') {
                        $v->errors()->add('audience', "Antes de generar el aviso a pacientes, escribe {$label}.");
                    }
                }
            }
            if ($incident->status === SecurityIncident::STATUS_CLOSED) {
                $v->errors()->add('audience', 'La vulneración está cerrada: reábrela para generar otro aviso.');
            }
        });
    }
}
