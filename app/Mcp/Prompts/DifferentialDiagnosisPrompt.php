<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('differential-diagnosis')]
#[Title('Diagnóstico Diferencial')]
#[Description('Sugiere diagnósticos diferenciales basados en síntomas y hallazgos clínicos')]
class DifferentialDiagnosisPrompt extends Prompt
{
    public function handle(Request $request): Response
    {
        $symptoms = $request->string('symptoms', '');
        $age = $request->string('age', '');
        $sex = $request->string('sex', '');
        $history = $request->string('medical_history', '');

        $context = '';
        if ($age) {
            $context .= "Edad: {$age} años. ";
        }
        if ($sex) {
            $context .= 'Sexo: '.($sex === 'M' ? 'Masculino' : 'Femenino').'. ';
        }
        if ($history) {
            $context .= "Antecedentes relevantes: {$history}. ";
        }

        return Response::text(
            "Dados los siguientes síntomas y hallazgos clínicos, sugiere diagnósticos diferenciales ordenados por probabilidad:\n\n".
            ($context ? "**Contexto del paciente:** {$context}\n\n" : '').
            "**Síntomas/Hallazgos:** {$symptoms}\n\n".
            "Para cada diagnóstico diferencial incluye:\n".
            "1. Código CIE-11 y nombre del diagnóstico\n".
            "2. Probabilidad relativa (alta/media/baja)\n".
            "3. Hallazgos que apoyan este diagnóstico\n".
            "4. Hallazgos que van en contra\n".
            "5. Estudios recomendados para confirmar/descartar\n\n".
            "Incluye al menos 3-5 diagnósticos diferenciales.\n".
            'Prioriza diagnósticos que no deben pasarse por alto (red flags).'
        );
    }

    public function arguments(): array
    {
        return [
            new Argument(name: 'symptoms', description: 'Síntomas y hallazgos clínicos del paciente', required: true),
            new Argument(name: 'age', description: 'Edad del paciente', required: false),
            new Argument(name: 'sex', description: 'Sexo del paciente (M/F)', required: false),
            new Argument(name: 'medical_history', description: 'Antecedentes médicos relevantes', required: false),
        ];
    }
}
