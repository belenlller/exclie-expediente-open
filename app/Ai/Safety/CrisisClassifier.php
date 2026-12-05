<?php

declare(strict_types=1);

namespace App\Ai\Safety;

use App\Ai\Agents\ClasificadorRiesgo;
use App\Ai\Routing\ClinicalModelRouter;
use Illuminate\Support\Facades\Log;

/**
 * Segunda capa de detección de riesgo: clasificador IA (Haiku) que SOLO
 * puede SUBIR el nivel de la CrisisGate determinista, nunca bajarlo.
 * Fail-open total: cualquier error → se queda el veredicto del gate y la
 * conversación sigue. La red de seguridad nunca depende de esta capa.
 */
class CrisisClassifier
{
    /**
     * @return string|null 'crisis' | 'elevated' | 'none' | null si falló/deshabilitado
     */
    public function classify(string $message, ?string $lastAssistantMessage = null): ?string
    {
        if (! config('psych_support.classifier_enabled', true)) {
            return null;
        }

        $model = (string) config('psych_support.classifier_model', 'claude-haiku-4-5');

        // Misma cadena con PHI que el chat (config/ai_phi.php).
        $provider = ClinicalModelRouter::claude($model);
        $modelOverride = null;

        $input = ($lastAssistantMessage !== null && trim($lastAssistantMessage) !== ''
                ? "PREGUNTA PREVIA DEL ASISTENTE:\n".mb_substr($lastAssistantMessage, -600)."\n\n"
                : '')
            ."MENSAJE DEL PACIENTE:\n".mb_substr($message, 0, 2000);

        try {
            $response = (new ClasificadorRiesgo)
                ->prompt($input, provider: $provider, model: $modelOverride, timeout: 12);
            $word = strtolower(trim((string) $response->text));

            foreach ([CrisisGate::CRISIS, CrisisGate::ELEVATED, CrisisGate::NONE] as $level) {
                if (str_contains($word, $level)) {
                    return $level;
                }
            }

            Log::warning('CrisisClassifier: respuesta no reconocida', ['raw' => mb_substr($word, 0, 60)]);

            return null;
        } catch (\Throwable $e) {
            // Fail-open: el gate determinista ya dio su veredicto.
            Log::warning('CrisisClassifier: falló (fail-open)', ['error' => mb_substr($e->getMessage(), 0, 200)]);

            return null;
        }
    }

    /**
     * Combina gate determinista + clasificador: el nivel SOLO sube.
     */
    public function upgrade(CrisisAssessment $gateResult, string $message, ?string $lastAssistantMessage = null): CrisisAssessment
    {
        if ($gateResult->isCrisis()) {
            return $gateResult; // ya está en el máximo
        }

        $aiLevel = $this->classify($message, $lastAssistantMessage);

        if ($aiLevel === CrisisGate::CRISIS) {
            return new CrisisAssessment(CrisisGate::CRISIS, array_merge($gateResult->matches, ['classifier:crisis']));
        }
        if ($aiLevel === CrisisGate::ELEVATED && $gateResult->level === CrisisGate::NONE) {
            return new CrisisAssessment(CrisisGate::ELEVATED, ['classifier:elevated']);
        }

        return $gateResult;
    }
}
