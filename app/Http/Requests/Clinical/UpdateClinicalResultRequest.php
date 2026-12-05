<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Services\ConsultationAccessGuard;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateClinicalResultRequest extends FormRequest
{
    /**
     * ClinicalResultPolicy::update (defecto del 2026-11-29): resultado del establecimiento actual y paciente visible.
     * Se revisa antes de validar, así un resultado ajeno responde 404 y no errores de validación.
     */
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('update', $this->route('result'));
    }

    public function rules(): array
    {
        return [
            // El paciente nuevo también: un resultado no se pasa a un paciente de otro establecimiento o que no ve.
            'patient_id' => ['required', 'integer', $this->visiblePatientRule()],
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
            $result = $this->route('result');

            if (! $this->hasFile('file') && empty($this->input('link')) && ! $result->file_id && ! $result->link) {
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
}
