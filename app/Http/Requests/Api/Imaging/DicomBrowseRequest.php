<?php

namespace App\Http\Requests\Api\Imaging;

use Illuminate\Foundation\Http\FormRequest;

class DicomBrowseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole([
            'Super Admin', 'Administrador', 'admin',
            'Médico', 'Asistente', 'Enfermería',
        ]);
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', 'min:1'], // sin exists: inexistente y ajeno dan el mismo 404 en el controlador
        ];
    }
}
