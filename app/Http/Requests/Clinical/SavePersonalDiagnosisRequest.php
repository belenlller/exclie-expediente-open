<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Services\DiagnosisCodingService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta/edición de un diagnóstico PERSONAL con su equivalencia oficial CIE-10/CIE-11 opcional.
 * La equivalencia solo se acepta si el código existe en el catálogo (cuando está cargado).
 */
class SavePersonalDiagnosisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        $exists = fn (string $type) => function (string $attribute, mixed $value, Closure $fail) use ($type) {
            if ($value === null || $value === '') {
                return;
            }
            if (app(DiagnosisCodingService::class)->verifyCode($type, (string) $value)['status'] === 'invalid') {
                $fail("El código {$value} no existe en el catálogo ".($type === 'CIE10' ? 'CIE-10' : 'CIE-11').'.');
            }
        };

        return [
            'code' => ['nullable', 'string', 'max:50'],
            'description' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:500'],
            'mapped_cie10_code' => ['nullable', 'string', 'max:20', $exists('CIE10')],
            'mapped_cie11_code' => ['nullable', 'string', 'max:30', $exists('CIE11')],
        ];
    }

    public function attributes(): array
    {
        return ['mapped_cie10_code' => 'equivalencia CIE-10', 'mapped_cie11_code' => 'equivalencia CIE-11'];
    }
}
