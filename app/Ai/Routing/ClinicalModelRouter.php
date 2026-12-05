<?php

declare(strict_types=1);

namespace App\Ai\Routing;

use App\Ai\Vertex\VertexAnthropic;
use App\Ai\Vertex\VertexGemini;
use Illuminate\Support\Facades\Http;

/**
 * Cadena de modelos para agentes con datos de pacientes (config/ai_phi.php).
 * Devuelve la lista provider => modelo que laravel/ai recorre con failover
 * (créditos agotados, sobrecarga, rate limit → siguiente eslabón).
 *
 * - claude():    Claude en Vertex → [Anthropic directo SOLO con
 *                AI_PHI_ALLOW_DIRECT_API] → Gemini en Vertex.
 * - residente(): Anthropic directo bajo tope mensual (decisión de producto, 
 *                créditos US$300) → Claude en Vertex → Gemini en Vertex.
 */
class ClinicalModelRouter
{
    public const GEMINI_FALLBACK = 'gemini-3.8-flash';

    /**
     * @return array<string, string>
     */
    public static function claude(string $model): array
    {
        $chain = [];

        if (VertexAnthropic::available()) {
            $chain['vertex-anthropic'] = $model;
        }

        if (config('ai_phi.allow_direct_fallback', false) && self::anthropicDirectAvailable()) {
            $chain['anthropic'] = $model;
        }

        $chain['gemini'] = self::GEMINI_FALLBACK;

        return $chain;
    }

    /**
     * @return array<string, string>
     */
    public static function residente(string $vertexModel): array
    {
        $budget = app(AnthropicDirectBudget::class);

        $chain = [];
        if ($budget->allows() && self::anthropicDirectAvailable()) {
            $chain['anthropic'] = (string) config('ai_phi.anthropic_direct.model', $vertexModel);
        }

        return $chain + self::claude($vertexModel);
    }

    /**
     * Ruta registrada en ai_usage_logs.provider_route a partir del provider
     * que de verdad respondió ($response->meta->provider).
     */
    public static function routeFor(?string $provider): string
    {
        return match ($provider) {
            'anthropic' => AnthropicDirectBudget::ROUTE,
            'vertex-anthropic' => 'vertex-anthropic',
            'gemini' => VertexGemini::enabled() ? 'vertex-gemini' : 'gemini-direct',
            default => (string) ($provider ?? 'desconocido'),
        };
    }

    /**
     * ¿La cuenta Anthropic tiene llave y créditos? Ping de 1 token (sin
     * PHI) cacheado 1 hora: se auto-recupera al fondear sin deploy.
     */
    public static function anthropicDirectAvailable(): bool
    {
        $key = config('services.anthropic.api_key');
        if (empty($key)) {
            return false;
        }

        return (bool) cache()->remember('residente.anthropic_ok', 3600, function () use ($key) {
            try {
                $resp = Http::timeout(8)
                    ->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
                    ->post('https://api.anthropic.com/v1/messages', [
                        // Haiku 4.5: el modelo vigente más barato para el ping.
                        'model' => 'claude-haiku-4-5',
                        'max_tokens' => 1,
                        'messages' => [['role' => 'user', 'content' => 'ping']],
                    ]);

                return $resp->successful();
            } catch (\Throwable) {
                return false;
            }
        });
    }
}
