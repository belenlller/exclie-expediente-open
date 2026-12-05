<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2;

use App\Domain\AiProxy\DTOs\AiRequestDTO;
use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiProxyService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sugerencia IA de fenotipos de obesidad (clasificación CORE/Edmonton adaptada)
 * para el bloque FenotipoObesidadBlock del form nutrition_bariatric.
 *
 * Pasa por AiProxyService → cobro automático de créditos al usuario.
 */
class AiPhenotypeSuggestionController extends Controller
{
    private const VALID_PHENOTYPES = [
        'adiposidad_central',
        'disglucemia_ir',
        'dislipidemia_aterogenica',
        'hipertensivo_retencion',
        'hepatico_masld',
        'sueno_apetito',
        'sarcopenia_baja_aptitud',
        'neuroconductual',
        'iatrogenico_endocrino',
    ];

    public function __construct(
        private readonly AiProxyService $aiProxy,
    ) {}

    public function suggest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'antropometria'    => ['nullable', 'array'],
            'laboratorios'     => ['nullable', 'array'],
            'antecedentes'     => ['nullable', 'array'],
            'tamiz_sintomas'   => ['nullable', 'array'],
        ]);

        $payload = [
            'antropometria'  => $validated['antropometria']  ?? [],
            'laboratorios'   => $validated['laboratorios']   ?? [],
            'antecedentes'   => $validated['antecedentes']   ?? [],
            'tamiz_sintomas' => $validated['tamiz_sintomas'] ?? [],
        ];

        $datosJson = json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        $prompt = <<<PROMPT
Eres un experto en medicina de la obesidad. Basándote en los siguientes datos del paciente, sugiere los fenotipos de obesidad predominantes (clasificación CORE/Edmonton adaptada).

RESPONDE ÚNICAMENTE en JSON válido, sin markdown ni texto adicional:
{"fenotipos": ["adiposidad_central"|"disglucemia_ir"|"dislipidemia_aterogenica"|"hipertensivo_retencion"|"hepatico_masld"|"sueno_apetito"|"sarcopenia_baja_aptitud"|"neuroconductual"|"iatrogenico_endocrino"], "dominante": "string (uno de los anteriores)", "razonamiento": "string breve en español"}

Datos del paciente:
{$datosJson}
PROMPT;

        try {
            $user = $request->user();

            if (! $user) {
                return response()->json(['error' => 'No autenticado'], 401);
            }

            $aiRequest = new AiRequestDTO(
                modelSlug: AiFeature::DIAGNOSTICO->defaultModelSlug(),
                messages: [
                    ['role' => 'user', 'content' => $prompt],
                ],
                feature: AiFeature::DIAGNOSTICO,
                featureContext: 'fenotipo_obesidad:user:'.$user->id,
                temperature: 0.2,
                systemPrompt: 'Eres un experto en medicina de la obesidad. Respondes únicamente JSON válido.',
                providerExtras: [
                    'response_mime_type' => 'application/json',
                ],
            );

            $response = $this->aiProxy->complete($user, $aiRequest);

            $raw = trim((string) $response->content);

            // Limpiar posibles fences de markdown si el modelo los emite
            $raw = preg_replace('/^```(?:json)?\s*/i', '', $raw);
            $raw = preg_replace('/\s*```$/', '', $raw);

            $parsed = json_decode($raw, true);

            if (! is_array($parsed)) {
                throw new \RuntimeException('Respuesta IA no es JSON válido: '.substr($raw, 0, 200));
            }

            $fenotipos = array_values(array_filter(
                (array) ($parsed['fenotipos'] ?? []),
                fn ($f) => is_string($f) && in_array($f, self::VALID_PHENOTYPES, true)
            ));

            $dominante = is_string($parsed['dominante'] ?? null) ? $parsed['dominante'] : null;
            if ($dominante !== null && ! in_array($dominante, self::VALID_PHENOTYPES, true)) {
                $dominante = $fenotipos[0] ?? null;
            }

            $razonamiento = is_string($parsed['razonamiento'] ?? null)
                ? $parsed['razonamiento']
                : '';

            if (empty($fenotipos)) {
                throw new \RuntimeException('La IA no identificó fenotipos válidos.');
            }

            return response()->json([
                'fenotipos'    => $fenotipos,
                'dominante'    => $dominante ?? $fenotipos[0],
                'razonamiento' => $razonamiento,
            ]);
        } catch (Throwable $e) {
            // B5 (2026-11-29): al registro sin SQL con valores (al cliente ya iba un mensaje genérico).
            \App\Support\SafeClientError::log('AiPhenotypeSuggestionController::suggest error', $e, [
                'user_id' => optional($request->user())->id,
            ]);

            return response()->json([
                'error' => 'Servicio no disponible',
            ], 500);
        }
    }
}
