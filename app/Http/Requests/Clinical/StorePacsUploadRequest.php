<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class StorePacsUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $patient = $this->route('patient');
        $orgId = (int) ($this->user()?->current_organization_id ?? 0);

        return $orgId > 0 && (int) $patient->organization_id === $orgId;
    }

    public function rules(): array
    {
        return [
            'file' => 'required|file|mimes:zip|max:2097152', // 2 GB
        ];
    }

    public function messages(): array
    {
        return [
            'file.max' => 'El archivo DICOM no puede exceder 2 GB.',
            'file.mimes' => 'Solo se aceptan archivos ZIP.',
        ];
    }
}
