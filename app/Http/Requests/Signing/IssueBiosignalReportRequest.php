<?php

namespace App\Http\Requests\Signing;

/** Informe del especialista sobre un estudio de bioseñales: lo redacta el médico. */
class IssueBiosignalReportRequest extends IssueSignedDocumentRequest
{
    public function rules(): array
    {
        return [
            'tecnica' => ['nullable', 'string', 'max:3000'],
            'hallazgos' => ['required', 'string', 'min:10', 'max:20000'],
            'conclusion' => ['required', 'string', 'min:5', 'max:5000'],
            'recomendaciones' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function attributes(): array
    {
        return ['conclusion' => 'conclusión'];
    }
}
