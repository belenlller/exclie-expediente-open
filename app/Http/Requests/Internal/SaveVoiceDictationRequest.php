<?php

namespace App\Http\Requests\Internal;

use App\Models\Consultation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveVoiceDictationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'session_id' => 'required|uuid',
            // Opcional (el microservicio hoy no lo manda): si viene, debe ser el paciente de la consulta.
            'patient_id' => 'sometimes|nullable|integer',
            'audio_gcs_uri' => 'required|string|starts_with:gs://',
            'transcription' => 'required|string',
            'structured_documents' => 'required|array',
            'structured_documents.soap_note' => 'nullable|array',
            // OJO: validated() DESCARTA las subclaves no listadas aquí. Si el
            // microservicio agrega una clave nueva, hay que declararla o se pierde.
            'structured_documents.vital_signs' => 'nullable|array',
            'structured_documents.diagnoses' => 'nullable|array',
            'structured_documents.reason' => 'nullable|string',
            'structured_documents.prescriptions' => 'nullable|array',
            'structured_documents.patient_indications' => 'nullable|string',
            'structured_documents.study_requests' => 'nullable|array',
            'structured_documents.disability_certificate' => 'nullable|array',
            'structured_documents.referrals' => 'nullable|array',
            'structured_documents.alerts' => 'nullable|array',
            'structured_documents.ai_confidence' => 'nullable|numeric|between:0,1',
            'ai_metadata' => 'required|array',
            'ai_metadata.provider' => 'required|string',
            'ai_metadata.model' => 'required|string',
            'ai_metadata.tokens_used' => 'required|integer|min:0',
            'ai_metadata.latency_ms' => 'required|integer|min:0',
        ];
    }

    /**
     * Un dictado del paciente X no se guarda en la consulta del paciente Y (seguimiento 2 de la revisión de seguridad,
     * 2026-11-25). Con el scope de la consulta: si el usuario no la ve, aquí no se dice nada y el controlador responde 404.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $patientId = $this->input('patient_id');
                if ($patientId === null || $validator->errors()->has('patient_id')) {
                    return;
                }

                $consultationPatientId = Consultation::query()
                    ->whereKey((int) $this->route('consultation'))
                    ->value('patient_id');

                if ($consultationPatientId !== null && (int) $consultationPatientId !== (int) $patientId) {
                    $validator->errors()->add('patient_id', 'El paciente del dictado no es el de la consulta.');
                }
            },
        ];
    }
}
