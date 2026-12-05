<?php

namespace App\Http\Requests\Clinical;

use App\Models\BiosignalStudy;
use Illuminate\Foundation\Http\FormRequest;

class StoreBiosignalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        $allowed = implode(',', BiosignalStudy::$allowedExtensions);

        return [
            'file' => [
                'required',
                'file',
                'max:204800', // 200 MB
                function (string $attribute, mixed $value, \Closure $fail) {
                    // Validar por extensión del nombre original (los formatos médicos no tienen MIME estándar)
                    $ext = strtolower($value->getClientOriginalExtension());
                    if (! in_array($ext, BiosignalStudy::$allowedExtensions, true)) {
                        $fail("Formato .{$ext} no soportado. Formatos válidos: EDF, BDF, EEG, ECG.");
                    }
                },
            ],
            'specialty' => [
                'nullable',
                'string',
                'in:neurologia,cardiologia,ginecologia,general',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Debe seleccionar un archivo de bioseñal.',
            'file.max' => 'El archivo no debe exceder 200 MB.',
        ];
    }
}
