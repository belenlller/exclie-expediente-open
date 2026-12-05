<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Models\Consultation;
use Illuminate\Foundation\Http\FormRequest;

class StoreClinicalResultRequest extends FormRequest
{
    public const CONSULTATION_OTHER_PATIENT = 'La consulta seleccionada no es de este paciente.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Defecto del 2026-11-29: aceptaba cualquier paciente y cualquier consulta que existieran. El resultado se
            // guarda con el establecimiento actual, así que el paciente es de ahí y visible (la regla del expediente)
            // y la consulta, si se liga, es de ese paciente y de ese establecimiento.
            'patient_id' => ['required', 'integer', $this->visiblePatientRule()],
            'consultation_id' => ['nullable', 'integer', $this->consultationOfPatientRule()],
            'title' => 'required|string|max:191',
            'result_text' => 'nullable|string',
            'observed_at' => 'required|date',
            'link' => 'nullable|url|max:500',
            'file' => 'nullable|file|max:20480',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->hasFile('file') && empty($this->input('link'))) {
                $validator->errors()->add('file', 'Debe proporcionar un archivo o un enlace.');
                $validator->errors()->add('link', 'Debe proporcionar un archivo o un enlace.');
            }
        });
    }

    /** El mismo mensaje si el paciente no existe o no es visible, como en ConsultationStoreRequest. */
    protected function visiblePatientRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! app(ConsultationAccessGuard::class)->patientIsVisible($this->user(), (int) $value)) {
                $fail(ConsultationAccessGuard::PATIENT_NOT_VISIBLE);
            }
        };
    }

    /** Consulta del paciente, del establecimiento actual y no borrada (revisión del 2026-11-29). */
    protected function consultationOfPatientRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $belongs = Consultation::withoutGlobalScopes()
                ->whereKey((int) $value)
                ->whereNull('deleted_at')
                ->where('patient_id', (int) $this->input('patient_id'))
                ->where('organization_id', (int) ($this->user()?->current_organization_id ?? 0))
                ->exists();

            if (! $belongs) {
                $fail(self::CONSULTATION_OTHER_PATIENT);
            }
        };
    }
}
