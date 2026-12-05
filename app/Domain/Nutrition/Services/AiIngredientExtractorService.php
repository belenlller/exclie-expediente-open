<?php

declare(strict_types=1);

namespace App\Domain\Nutrition\Services;

use App\Support\ProviderErrorSummary;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiIngredientExtractorService
{
    private const MODEL = 'gemini-3.8-flash';

    private const FALLBACK_MODEL = 'gemini-3.5-flash';

    private const SYSTEM_PROMPT = <<<'PROMPT'
Eres un nutriólogo experto. Tu tarea es analizar el contenido proporcionado (texto, imagen, PDF, tabla)
e identificar TODOS los ingredientes alimenticios mencionados.

Para cada ingrediente devuelve un objeto JSON con estos campos. Si un valor no se infiere del
contenido, estimalo conservadoramente con base en valores tipicos por 100g del alimento real.

CAMPOS:
- name (string, requerido): nombre del ingrediente en espanol, sin marca.
- family (string|null): familia (Proteina, Fruta, Verdura, Cereal, Lacteo, Grasa, Leguminosa, Condimento, Bebida).
- brand (string|null): marca solo si se menciona explicitamente.
- serving_size (number): porcion de referencia. Default 100.
- serving_unit (string): unidad de la porcion. Default "g".
- kcal (number): calorias por la porcion serving_size.
- protein_g (number): proteina en gramos.
- carbs_g (number): carbohidratos en gramos.
- fat_g (number): grasa en gramos.
- fiber_g (number): fibra en gramos.
- sodium_mg (number): sodio en miligramos.
- synonyms (array<string>|null): sinonimos o nombres alternativos si se infieren.

REGLAS:
1. NO inventes ingredientes que no esten en el contenido.
2. Si el contenido no tiene informacion nutricional, infierela de tu conocimiento tecnico (valores por 100g del alimento).
3. Responde UNICAMENTE con un array JSON. Sin markdown, sin texto adicional.
4. Si no encuentras ningun ingrediente, devuelve array vacio [].
PROMPT;

    /**
     * Extract ingredients from text and/or a file (image, PDF, etc.).
     *
     * @return array<int, array{name:string, family:?string, brand:?string, serving_size:float, serving_unit:string, kcal:float, protein_g:float, carbs_g:float, fat_g:float, fiber_g:float, sodium_mg:float, synonyms:?array}>
     */
    public function extract(?string $text, ?string $fileBase64, ?string $fileMime): array
    {
        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            throw new Exception('GEMINI_API_KEY no configurada.');
        }

        if (empty($text) && empty($fileBase64)) {
            throw new Exception('Debes enviar texto o un archivo.');
        }

        $parts = [['text' => self::SYSTEM_PROMPT]];

        if (! empty($fileBase64) && ! empty($fileMime)) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $fileMime,
                    'data' => $fileBase64,
                ],
            ];
        }

        if (! empty($text)) {
            $parts[] = ['text' => "Contenido textual a analizar:\n\n".$text];
        }

        $payload = [
            'contents' => [
                ['role' => 'user', 'parts' => $parts],
            ],
            'generationConfig' => [
                'temperature' => 0.2,
                'responseMimeType' => 'application/json',
                'maxOutputTokens' => 32768,
            ],
        ];

        $json = $this->callWithFallback($apiKey, $payload);

        return $this->normalize($json);
    }

    private function callWithFallback(string $apiKey, array $payload): array
    {
        foreach ([self::MODEL, self::FALLBACK_MODEL] as $model) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
                $resp = Http::timeout(120)->withHeaders(['x-goog-api-key' => $apiKey])->post($url, $payload);

                if (! $resp->successful()) {
                    // Sin el cuerpo: puede repetir lo enviado (seguimiento de la revisión de seguridad 2026-11-25).
                    Log::warning('AiIngredientExtractor: modelo falló', ['model' => $model]
                        + ProviderErrorSummary::fromResponse($resp));

                    continue;
                }

                $body = $resp->json();
                $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? null;
                if (! is_string($text) || $text === '') {
                    // Solo por qué terminó o se bloqueó, no la respuesta completa.
                    Log::warning('AiIngredientExtractor: respuesta vacía', [
                        'model' => $model,
                        'finish_reason' => $body['candidates'][0]['finishReason'] ?? null,
                        'block_reason' => $body['promptFeedback']['blockReason'] ?? null,
                    ]);

                    continue;
                }

                $clean = trim(preg_replace('/```(?:json)?\s*/i', '', $text));
                $decoded = json_decode($clean, true);
                if (! is_array($decoded)) {
                    // Try to recover from truncated JSON: clip after last complete object.
                    $repaired = $this->repairTruncatedJsonArray($clean);
                    $decoded = $repaired !== null ? json_decode($repaired, true) : null;
                }
                if (! is_array($decoded)) {
                    // Sin el texto: repite lo que se mandó a extraer (seguimiento 2 de la revisión de seguridad,
                    // 2026-11-25). El largo y el motivo de fin bastan para ver si se cortó.
                    Log::warning('AiIngredientExtractor: JSON inválido', [
                        'model' => $model,
                        'length' => mb_strlen($text),
                        'finish_reason' => $body['candidates'][0]['finishReason'] ?? null,
                    ]);

                    continue;
                }

                Log::info('AiIngredientExtractor: ok', ['model' => $model, 'count' => count($decoded)]);

                return $decoded;
            } catch (\Throwable $e) {
                Log::warning('AiIngredientExtractor: excepción', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        throw new Exception('No se pudo obtener una respuesta válida de Gemini.');
    }

    /**
     * If the model returned a truncated JSON array (cut mid-object), try to
     * close it at the last complete `}` and wrap with `]`. Returns null if
     * the input doesn't look like an array.
     */
    private function repairTruncatedJsonArray(string $raw): ?string
    {
        $s = ltrim($raw);
        if ($s === '' || $s[0] !== '[') {
            return null;
        }

        // Find the last balanced `}` whose enclosing structure is the top-level array.
        $depth = 0;
        $lastValidEnd = -1;
        $inString = false;
        $escape = false;
        for ($i = 1, $n = strlen($s); $i < $n; $i++) {
            $c = $s[$i];
            if ($inString) {
                if ($escape) {
                    $escape = false;
                } elseif ($c === '\\') {
                    $escape = true;
                } elseif ($c === '"') {
                    $inString = false;
                }
                continue;
            }
            if ($c === '"') {
                $inString = true;
            } elseif ($c === '{') {
                $depth++;
            } elseif ($c === '}') {
                $depth--;
                if ($depth === 0) {
                    $lastValidEnd = $i;
                }
            }
        }

        if ($lastValidEnd < 0) {
            return '[]';
        }

        return substr($s, 0, $lastValidEnd + 1).']';
    }

    private function normalize(array $items): array
    {
        $out = [];
        foreach ($items as $it) {
            if (! is_array($it) || empty($it['name'])) {
                continue;
            }
            $out[] = [
                'name' => trim((string) $it['name']),
                'family' => isset($it['family']) ? (string) $it['family'] : null,
                'brand' => isset($it['brand']) ? (string) $it['brand'] : null,
                'serving_size' => isset($it['serving_size']) ? (float) $it['serving_size'] : 100.0,
                'serving_unit' => isset($it['serving_unit']) && is_string($it['serving_unit']) ? $it['serving_unit'] : 'g',
                'kcal' => isset($it['kcal']) ? (float) $it['kcal'] : 0,
                'protein_g' => isset($it['protein_g']) ? (float) $it['protein_g'] : 0,
                'carbs_g' => isset($it['carbs_g']) ? (float) $it['carbs_g'] : 0,
                'fat_g' => isset($it['fat_g']) ? (float) $it['fat_g'] : 0,
                'fiber_g' => isset($it['fiber_g']) ? (float) $it['fiber_g'] : 0,
                'sodium_mg' => isset($it['sodium_mg']) ? (float) $it['sodium_mg'] : 0,
                'synonyms' => isset($it['synonyms']) && is_array($it['synonyms']) ? array_values(array_filter(array_map('strval', $it['synonyms']))) : null,
            ];
        }

        return $out;
    }
}
