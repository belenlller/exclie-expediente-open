<?php

namespace App\Http\Requests\Signing;

use Illuminate\Foundation\Http\FormRequest;

class CancelIssuedDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (int) $this->route('issuedDocument')?->issuer_user_id === (int) $this->user()?->id;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }
}
