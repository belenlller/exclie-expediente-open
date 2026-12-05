<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('patient-summary')]
#[Title('Resumen del Paciente')]
#[Description('Resume el historial clínico completo de un paciente en formato conciso')]
class PatientSummaryPrompt extends Prompt
{
    public function handle(Request $request): Response
    {
        $patientName = $request->string('patient_name', 'el paciente');
        $focus = $request->string('focus', 'general');

        return Response::text(
            "Resume el historial clínico de {$patientName} en un formato conciso y profesional.\n\n".
            "Enfoque: {$focus}\n\n".
            "El resumen debe incluir:\n\n".
            "### 1. Datos Generales\n".
            "- Edad, sexo, tipo de sangre\n".
            "- Antecedentes relevantes (crónicos, quirúrgicos, familiares)\n".
            "- Alergias\n\n".
            "### 2. Historia Clínica Reciente\n".
            "- Últimas consultas con diagnósticos principales\n".
            "- Evolución de los padecimientos\n".
            "- Tratamientos actuales\n\n".
            "### 3. Resultados Relevantes\n".
            "- Últimos laboratorios con valores importantes\n".
            "- Estudios de gabinete relevantes\n\n".
            "### 4. Consideraciones Especiales\n".
            "- Interacciones medicamentosas potenciales\n".
            "- Factores de riesgo\n".
            "- Seguimiento pendiente\n\n".
            "Formato: 3 párrafos máximo, lenguaje profesional médico.\n".
            'Útil para que un médico tenga contexto rápido antes de una consulta.'
        );
    }

    public function arguments(): array
    {
        return [
            new Argument(name: 'patient_name', description: 'Nombre del paciente', required: true),
            new Argument(name: 'focus', description: 'Enfoque del resumen: general, cardiovascular, endocrino, etc.', required: false),
        ];
    }
}
