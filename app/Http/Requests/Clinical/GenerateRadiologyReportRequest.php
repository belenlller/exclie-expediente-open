<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class GenerateRadiologyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'stored_file_id' => ['nullable', 'integer', 'exists:stored_files,id'],
            'radiology_upload_id' => ['nullable', 'integer', 'exists:radiology_uploads,id'],
            'study_instance_uid' => ['nullable', 'string', 'max:255'],
            'modality' => ['required', 'string', 'in:CR,DX,CT,MR,PT,US,MG'],
            'body_part' => ['required', 'string', 'max:100'],
            'clinical_info' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'modality.in' => 'La modalidad debe ser: CR, DX, CT, MR, PT, US o MG.',
            'body_part.required' => 'La región anatómica es obligatoria.',
        ];
    }
}
