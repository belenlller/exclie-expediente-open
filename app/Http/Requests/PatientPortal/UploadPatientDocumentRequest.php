<?php

namespace App\Http\Requests\PatientPortal;

use Illuminate\Foundation\Http\FormRequest;

class UploadPatientDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Paciente') ?? false;
    }

    public function rules(): array
    {
        return [
            // Opcional: sin consulta, el archivo queda ligado al expediente del paciente (el controlador verifica
            // que la consulta, si viene, sea suya).
            'consultation_id' => ['nullable', 'integer', 'exists:consultations,id'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'category' => ['required', 'in:resultado_lab,estudio_gabinete,otro'],
            'description' => ['nullable', 'string', 'max:500'],
            'document_date' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.max' => 'El archivo no puede exceder 10 MB.',
            'file.mimes' => 'Solo se aceptan archivos PDF, JPG y PNG.',
            'category.in' => 'Categoría no válida.',
            'consultation_id.exists' => 'La consulta seleccionada no existe.',
        ];
    }
}
