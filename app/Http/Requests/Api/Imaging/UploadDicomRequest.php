<?php

namespace App\Http\Requests\Api\Imaging;

use Illuminate\Foundation\Http\FormRequest;

class UploadDicomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'dicom_file' => ['required', 'file', 'mimes:dcm', 'max:2097152'],
            'patient_id' => ['required', 'integer', 'min:1'], // sin exists: inexistente y ajeno dan el mismo 404 en el controlador
        ];
    }
}
