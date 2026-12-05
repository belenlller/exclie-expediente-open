<?php

declare(strict_types=1);

namespace App\Http\Requests\Identity;

use Illuminate\Foundation\Http\FormRequest;

class ExtractIneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('crear pacientes') ?? false;
    }

    public function rules(): array
    {
        return [
            'photo' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,image/heic,image/heif',
                'max:10240',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Debes capturar o subir una foto del documento.',
            'photo.mimetypes' => 'Formato no soportado. Usa una foto JPG, PNG, WebP o HEIC.',
            'photo.max' => 'La imagen no debe pesar más de 10 MB.',
        ];
    }
}
