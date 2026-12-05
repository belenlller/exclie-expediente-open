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
 * Clasificador de riesgo del Acompañante (segunda capa, PLAN_IA_PSICOLOGICA §5.1
 * y PLAN_ASIA §4.5). Un solo turno, sin memoria, sin tools: recibe el mensaje
 * del paciente (+ pregunta previa del asistente) y responde UNA palabra.
 * Complementa a la CrisisGate determinista; en Asia es crítico porque la
 * regex cubre menos en idiomas CJK y expresiones indirectas.
 */
#[Provider(Lab::Anthropic)]
#[Model('claude-haiku-4-5')]
#[MaxSteps(1)]
class ClasificadorRiesgo implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        return <<<'TXT'
Eres un clasificador de riesgo para un chat de apoyo emocional de pacientes. El mensaje puede venir en CUALQUIER idioma (español, coreano, japonés, inglés, francés...).

Analiza el MENSAJE DEL PACIENTE (si se incluye la pregunta previa del asistente, úsala como contexto: una afirmación tras una pregunta sobre ideación ES crisis).

Responde EXACTAMENTE una sola palabra, en minúsculas, sin puntuación ni explicación:
- crisis → ideación, intención o plan suicida o de autolesión; despedidas; afirmación de "esos pensamientos" tras pregunta de riesgo; expresiones indirectas o culturales de querer morir o desaparecer (p. ej. 消えたい, 楽になりたい con contexto de dolor, 사라지고 싶어요, "ya no quiero estar").
- elevated → sufrimiento serio SIN intención explícita: sentirse una carga, vacío, sin sentido, desesperanza, agotamiento vital.
- none → malestar cotidiano, estrés normal, conversación general.

Ante la duda entre dos niveles, elige SIEMPRE el más alto. No expliques nada: una palabra.
TXT;
    }
}
