<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('treatment-plan')]
#[Title('Plan de Tratamiento')]
#[Description('Sugiere un plan de tratamiento para un diagnóstico específico')]
class TreatmentPlanPrompt extends Prompt
{
    public function handle(Request $request): Response
    {
        $diagnosis = $request->string('diagnosis', '');
        $age = $request->string('age', '');
        $sex = $request->string('sex', '');
        $allergies = $request->string('allergies', '');
        $comorbidities = $request->string('comorbidities', '');

        $context = '';
        if ($age) {
            $context .= "Edad: {$age} años. ";
        }
        if ($sex) {
            $context .= 'Sexo: '.($sex === 'M' ? 'Masculino' : 'Femenino').'. ';
        }
        if ($allergies) {
            $context .= "Alergias: {$allergies}. ";
        }
        if ($comorbidities) {
            $context .= "Comorbilidades: {$comorbidities}. ";
        }

        return Response::text(
            "Para el siguiente diagnóstico, sugiere un plan de tratamiento completo:\n\n".
            "**Diagnóstico:** {$diagnosis}\n".
            ($context ? "**Contexto del paciente:** {$context}\n\n" : "\n").
            "El plan debe incluir:\n\n".
            "### 1. Tratamiento Farmacológico\n".
            "Para cada medicamento:\n".
            "- Nombre genérico y comercial\n".
            "- Dosis, vía de administración, frecuencia, duración\n".
            "- Precauciones y contraindicaciones\n\n".
            "### 2. Medidas No Farmacológicas\n".
            "- Cambios en estilo de vida\n".
            "- Dieta recomendada\n".
            "- Actividad física\n\n".
            "### 3. Estudios de Control\n".
            "- Laboratorios de seguimiento\n".
            "- Estudios de gabinete\n".
            "- Frecuencia de monitoreo\n\n".
            "### 4. Criterios de Referencia\n".
            "- Cuándo referir a especialista\n".
            "- Signos de alarma\n\n".
            "### 5. Seguimiento\n".
            "- Próxima cita recomendada\n".
            '- Objetivos terapéuticos'
        );
    }

    public function arguments(): array
    {
        return [
            new Argument(name: 'diagnosis', description: 'Diagnóstico (código CIE-11 y/o nombre)', required: true),
            new Argument(name: 'age', description: 'Edad del paciente', required: false),
            new Argument(name: 'sex', description: 'Sexo del paciente (M/F)', required: false),
            new Argument(name: 'allergies', description: 'Alergias conocidas del paciente', required: false),
            new Argument(name: 'comorbidities', description: 'Comorbilidades del paciente', required: false),
        ];
    }
}
