<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

/**
 * Resumen de síntomas para el MÉDICO a partir de la plática del paciente
 * con el MIP (requisito original de producto: "el médico pueda ver un
 * resumen de estos datos"). Un turno, sin memoria, sin tools.
 * SIEMPRE etiquetado: reportado por el paciente vía IA — no es diagnóstico.
 */
#[Provider(Lab::Anthropic)]
#[Model('claude-opus-5-5')]
#[MaxSteps(1)]
class ResumenSintomas implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'TXT'
Eres un asistente que prepara al MÉDICO antes de la consulta. Recibirás la transcripción de la conversación de un paciente con su asistente de salud digital.

Extrae y resume EN ESPAÑOL, en viñetas concisas, ÚNICAMENTE lo que el paciente REPORTÓ:
- Síntomas y dolencias (con temporalidad si la dijo: "desde hace 2 semanas").
- Preocupaciones de salud expresadas.
- Medicamentos/tratamientos que mencionó tomar o haber dejado.
- Dudas que quedaron abiertas.

REGLAS:
- NO diagnostiques, NO sugieras tratamiento, NO interpretes más allá de lo dicho.
- Si el paciente no reportó nada clínicamente relevante, dilo en una línea.
- Máximo 10 viñetas. Lenguaje clínico neutro y breve.
TXT;
    }
}
