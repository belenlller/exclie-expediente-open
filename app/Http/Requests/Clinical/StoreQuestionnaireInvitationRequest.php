<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación al generar un enlace de cuestionario para un paciente.
 * Caducidad con tope de 5 días (CreateQuestionnaireInvitationAction::MAX_DAYS).
 */
class StoreQuestionnaireInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // gate de ruta: can:access-clinical; ownership se verifica en el controller
    }

    public function rules(): array
    {
        return [
            'instrument_code' => ['required', 'string', 'exists:questionnaire_instruments,code'],
            'days' => ['required', 'integer', 'min:1', 'max:'.CreateQuestionnaireInvitationAction::MAX_DAYS],
        ];
    }
}
