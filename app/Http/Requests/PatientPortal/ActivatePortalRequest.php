<?php

namespace App\Http\Requests\PatientPortal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ActivatePortalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El enlace firmado + el token del broker son la autorización.
    }

    public function rules(): array
    {
        return [
            'password' => ['required', Password::defaults(), 'confirmed'],
        ];
    }
}
