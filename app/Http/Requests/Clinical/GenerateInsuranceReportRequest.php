<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Clinical\Services\InformesAseguradoraService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Informe para aseguradora multi-consulta: la consulta de la ruta es la PRINCIPAL;
 * consultation_ids son las de evolución (mismo paciente, máximo 10 en total).
 */
class GenerateInsuranceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'aseguradora' => ['required', 'string', Rule::in(InformesAseguradoraService::activeKeys())],
            'consultation_ids' => ['nullable', 'array', 'max:'.InformesAseguradoraService::MAX_CONSULTATIONS],
            'consultation_ids.*' => ['integer', 'distinct'],
            'onset_date' => ['nullable', 'date', 'before_or_equal:today'],
            'code_preference' => ['nullable', Rule::in(InformesAseguradoraService::CODE_PREFERENCES)],
        ];
    }

    public function attributes(): array
    {
        return [
            'consultation_ids' => 'consultas seleccionadas',
            'onset_date' => 'fecha de inicio del padecimiento',
            'code_preference' => 'codificación',
        ];
    }

    public function messages(): array
    {
        return [
            'consultation_ids.max' => 'Selecciona como máximo '.InformesAseguradoraService::MAX_CONSULTATIONS.' consultas.',
        ];
    }
}
