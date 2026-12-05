<?php

namespace App\Http\Requests\Api\Imaging;

use Illuminate\Foundation\Http\FormRequest;

class GetWadoUrlRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'study_uid' => ['required', 'string', 'regex:/^[0-9.]{1,64}$/'],
            'series_uid' => ['required', 'string', 'regex:/^[0-9.]{1,64}$/'],
            'instance_uid' => ['required', 'string', 'regex:/^[0-9.]{1,64}$/'],
            'patient_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
