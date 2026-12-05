<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('result-interpretation')]
#[Title('Interpretación de Resultados')]
#[Description('Interpreta resultados de laboratorio o estudios de gabinete')]
class ResultInterpretationPrompt extends Prompt
{
    public function handle(Request $request): Response
    {
        $results = $request->string('results', '');
        $context = $request->string('clinical_context', '');
        $age = $request->string('age', '');
        $sex = $request->string('sex', '');

        $patientInfo = '';
        if ($age) {
            $patientInfo .= "Edad: {$age} años. ";
        }
        if ($sex) {
            $patientInfo .= 'Sexo: '.($sex === 'M' ? 'Masculino' : 'Femenino').'. ';
        }

        return Response::text(
            "Interpreta los siguientes resultados de laboratorio/gabinete:\n\n".
            ($patientInfo ? "**Paciente:** {$patientInfo}\n" : '').
            ($context ? "**Contexto clínico:** {$context}\n\n" : "\n").
            "**Resultados:**\n{$results}\n\n".
            "La interpretación debe incluir:\n\n".
            "1. **Valores alterados:** Identificar qué valores están fuera de rango normal\n".
            "2. **Significado clínico:** Qué indica cada alteración\n".
            "3. **Correlación:** Relación entre los diferentes hallazgos\n".
            "4. **Diagnósticos sugeridos:** Patologías compatibles con estos resultados\n".
            "5. **Recomendaciones:** Estudios adicionales o seguimiento necesario\n".
            "6. **Urgencia:** Indicar si algún valor requiere atención inmediata\n\n".
            'Usar rangos de referencia estándar para población mexicana cuando aplique.'
        );
    }

    public function arguments(): array
    {
        return [
            new Argument(name: 'results', description: 'Resultados de laboratorio o gabinete (texto libre o estructurado)', required: true),
            new Argument(name: 'clinical_context', description: 'Contexto clínico del paciente (diagnóstico previo, síntomas)', required: false),
            new Argument(name: 'age', description: 'Edad del paciente', required: false),
            new Argument(name: 'sex', description: 'Sexo del paciente (M/F)', required: false),
        ];
    }
}
