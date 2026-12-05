<?php

namespace App\Http\Requests\Api\Imaging;

use Illuminate\Foundation\Http\FormRequest;

class ProxyDicomRequest extends FormRequest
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
            'study_uid' => ['required', 'string', 'regex:/^[0-9.]{1,64}$/'],
            'series_uid' => ['required', 'string', 'regex:/^[0-9.]{1,64}$/'],
            'instance_uid' => ['required', 'string', 'regex:/^[0-9.]{1,64}$/'],
            'patient_id' => ['required', 'integer', 'min:1'], // sin exists: inexistente y ajeno dan el mismo 404 en el controlador
        ];
    }
}
