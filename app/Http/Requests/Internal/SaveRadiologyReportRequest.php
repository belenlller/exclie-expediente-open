<?php

namespace App\Http\Requests\Internal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRadiologyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // El informe queda a nombre de quien lo pide (el usuario del JWT), como en la pantalla, donde
            // GenerateRadiologyReportDTO toma el usuario de la petición. Antes valía cualquier id de usuario
            // (seguimiento 2 de la revisión de seguridad, 2026-11-25).
            'requested_by_user_id' => ['required', 'integer', Rule::in([(int) $this->user()?->id])],
            'requested_by_specialty' => 'required|string|max:100',
            'modality' => 'required|string|max:20',
            'body_part' => 'required|string|max:100',
            'clinical_context' => 'nullable|string',
            'report' => 'required|array',
            'triage' => 'nullable|array',
            'triage_level' => 'nullable|in:urgent,review,normal',
            'ai_provider' => 'required|string|max:50',
            'ai_model' => 'required|string|max:100',
            'ai_tokens_used' => 'required|integer|min:0',
            'ai_latency_ms' => 'required|integer|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'requested_by_user_id.in' => 'El informe solo puede quedar a nombre de quien lo pide.',
        ];
    }
}
