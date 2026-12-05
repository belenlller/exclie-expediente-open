<?php

namespace App\Http\Requests\Privacy;

use Illuminate\Foundation\Http\FormRequest;

class AcceptLegalDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'documents' => ['required', 'array', 'min:1'],
            'documents.*' => ['integer', 'exists:legal_documents,id'],
            'accept' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return ['accept.accepted' => 'Para continuar necesitas aceptar el aviso de privacidad y las condiciones.'];
    }
}
