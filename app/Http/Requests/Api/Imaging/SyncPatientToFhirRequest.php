<?php

namespace App\Http\Requests\Api\Imaging;

use Illuminate\Foundation\Http\FormRequest;

class SyncPatientToFhirRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->can('manage-patients')
            || $user->hasRole(['Administrador', 'Médico']);
    }

    public function rules(): array
    {
        return [];
    }
}
