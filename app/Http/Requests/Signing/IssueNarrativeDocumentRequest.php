<?php

namespace App\Http\Requests\Signing;

use Illuminate\Validation\Rule;

/** Informe médico, referencia/contrarreferencia y constancia: texto que redacta el médico. */
class IssueNarrativeDocumentRequest extends IssueSignedDocumentRequest
{
    public function rules(): array
    {
        return match ($this->route('type')) {
            'informe' => [
                'titulo' => ['nullable', 'string', 'max:150'],
                'destinatario' => ['nullable', 'string', 'max:200'],
                'cuerpo' => ['required', 'string', 'min:10', 'max:20000'],
                'diagnostico' => ['nullable', 'string', 'max:2000'],
            ],
            'referencia' => [
                'modalidad' => ['required', Rule::in(['referencia', 'contrarreferencia'])],
                'establecimiento_envia' => ['nullable', 'string', 'max:200'],
                'establecimiento_destino' => ['required', 'string', 'max:200'],
                'servicio_destino' => ['nullable', 'string', 'max:150'],
                'motivo' => ['required', 'string', 'min:5', 'max:2000'],
                'resumen_clinico' => ['required', 'string', 'min:10', 'max:20000'],
                'impresion_diagnostica' => ['nullable', 'string', 'max:2000'],
                'terapeutica_empleada' => ['nullable', 'string', 'max:5000'],
            ],
            'constancia' => [
                'destinatario' => ['nullable', 'string', 'max:200'],
                'cuerpo' => ['required', 'string', 'min:10', 'max:10000'],
                'reposo_desde' => ['nullable', 'date', 'required_with:reposo_hasta'],
                'reposo_hasta' => ['nullable', 'date', 'after_or_equal:reposo_desde'],
            ],
            default => [],
        };
    }

    public function attributes(): array
    {
        return [
            'cuerpo' => 'texto', 'establecimiento_destino' => 'establecimiento que recibe', 'motivo' => 'motivo de envío',
            'resumen_clinico' => 'resumen clínico', 'reposo_desde' => 'inicio del reposo', 'reposo_hasta' => 'fin del reposo',
        ];
    }
}
