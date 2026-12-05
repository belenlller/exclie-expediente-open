<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('clinical-note')]
#[Title('Nota Clínica SOAP')]
#[Description('Genera una nota clínica en formato SOAP para un paciente con motivo de consulta específico')]
class ClinicalNotePrompt extends Prompt
{
    public function handle(Request $request): Response
    {
        $name = $request->string('patient_name', 'el paciente');
        $reason = $request->string('reason', 'consulta general');
        $age = $request->string('age', '');
        $sex = $request->string('sex', '');

        $demographics = '';
        if ($age) {
            $demographics .= ", {$age} años";
        }
        if ($sex) {
            $demographics .= ", sexo ".($sex === 'M' ? 'masculino' : 'femenino');
        }

        return Response::text(
            "Genera una nota clínica completa en formato SOAP para {$name}{$demographics}.\n\n".
            "Motivo de consulta: {$reason}\n\n".
            "La nota debe incluir:\n".
            "- **S (Subjetivo):** Síntomas referidos por el paciente, historia de la enfermedad actual, antecedentes relevantes\n".
            "- **O (Objetivo):** Hallazgos de exploración física, signos vitales esperados\n".
            "- **A (Análisis):** Diagnósticos diferenciales con códigos CIE-11, razonamiento clínico\n".
            "- **P (Plan):** Tratamiento farmacológico (medicamento, dosis, vía, frecuencia, duración), estudios solicitados, indicaciones generales, seguimiento\n\n".
            "Formato profesional para expediente médico electrónico mexicano (NOM-004-SSA3-2012).\n".
            "Usar códigos CIE-11 para diagnósticos.\n".
            'Incluir recomendaciones de estudios de laboratorio o gabinete si aplica.'
        );
    }

    public function arguments(): array
    {
        return [
            new Argument(name: 'patient_name', description: 'Nombre del paciente', required: true),
            new Argument(name: 'reason', description: 'Motivo de consulta', required: true),
            new Argument(name: 'age', description: 'Edad del paciente', required: false),
            new Argument(name: 'sex', description: 'Sexo del paciente (M/F)', required: false),
        ];
    }
}
