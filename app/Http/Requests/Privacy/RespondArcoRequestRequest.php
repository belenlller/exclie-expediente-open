<?php

namespace App\Http\Requests\Privacy;

use App\Models\ArcoRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondArcoRequestRequest extends FormRequest
{
    /** Solo el médico titular asignado o Super Admin atienden la solicitud. */
    public function authorize(): bool
    {
        $user = $this->user();
        $arco = $this->route('arcoRequest');

        return $user && $arco instanceof ArcoRequest
            && ($user->hasRole('Super Admin') || (int) $arco->responsible_user_id === (int) $user->id);
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['respond', 'extend', 'complete'])],
            'resolution' => ['required_if:action,respond', 'nullable', Rule::in(array_keys(ArcoRequest::RESOLUTIONS))],
            'text' => ['required_unless:action,complete', 'nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'text.required_unless' => 'Escribe la respuesta o el motivo; el paciente la verá en su portal.',
            'resolution.required_if' => 'Indica si la solicitud es procedente o improcedente.',
        ];
    }
}
