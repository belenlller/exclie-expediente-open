<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class StoreConsultationAddendumRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La autorización fina (creador/titular) vive en ConsultationPolicy::addendum
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:5', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'content' => 'contenido del addendum',
        ];
    }
}
