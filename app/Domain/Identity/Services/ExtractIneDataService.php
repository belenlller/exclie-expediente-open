<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Extrae datos de identidad desde la foto de un documento (INE/IFE) con
 * Gemini Vision. La imagen viaja solo en memoria como base64: NUNCA se
 * persiste a disco, storage ni logs (LFPDPPP — dato personal sensible).
 */
class ExtractIneDataService
{
    private const MODEL = 'gemini-3.8-flash';

    private const FALLBACK_MODEL = 'gemini-3.5-flash';

    private const SYSTEM_PROMPT = <<<'PROMPT'
Eres un sistema de extracción de datos de documentos de identidad mexicanos.
Analiza la imagen proporcionada. Si es una credencial para votar (INE o IFE),
extrae los datos visibles. Si es otro documento o no es legible, indícalo.

Responde UNICAMENTE con un objeto JSON (sin markdown, sin texto adicional) con estos campos:

- is_identity_document (boolean): true si la imagen es una credencial INE/IFE legible.
- document_type (string|null): "INE", "IFE" u "otro".
- curp (string|null): CURP de 18 caracteres tal como aparece.
- clave_elector (string|null): clave de elector si es visible.
- first_name (string|null): nombre(s) de pila.
- paternal_last_name (string|null): apellido paterno.
- maternal_last_name (string|null): apellido materno.
- birth_date (string|null): fecha de nacimiento en formato YYYY-MM-DD.
- sex (string|null): "M" para hombre, "F" para mujer.
- address (object|null): domicilio con campos:
  - street (string|null): calle.
  - ext_number (string|null): número exterior.
  - int_number (string|null): número interior.
  - neighborhood (string|null): colonia.
  - postal_code (string|null): código postal de 5 dígitos.
  - municipality (string|null): municipio o alcaldía.
  - state (string|null): estado.
- confidence (number): confianza global de la extracción entre 0 y 1.

REGLAS:
1. NO inventes datos. Si un campo no es legible o no aparece, usa null.
2. En el bloque NOMBRE del INE el orden es: apellido paterno, apellido materno, nombre(s).
3. Transcribe los textos tal como aparecen (mayúsculas del documento).
4. Si la imagen no es un documento de identidad, devuelve is_identity_document=false y los demás campos en null.
PROMPT;

    /**
     * @return array{is_identity_document:bool, document_type:?string, curp:?string, clave_elector:?string, first_name:?string, paternal_last_name:?string, maternal_last_name:?string, birth_date:?string, sex:?string, address:?array, confidence:float}
     */
    public function extract(string $imageBase64, string $imageMime): array
    {
        // La foto del INE es PHI: solo por Vertex AI (config/ai_phi.php).
        try {
            \App\Ai\Vertex\VertexGemini::assertUsable();
        } catch (\RuntimeException $e) {
            throw new Exception($e->getMessage(), 0, $e);
        }

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => self::SYSTEM_PROMPT],
                        [
                            'inline_data' => [
                                'mime_type' => $imageMime,
                                'data' => $imageBase64,
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
                'maxOutputTokens' => 4096,
            ],
        ];

        return $this->callWithFallback($payload);
    }

    private function callWithFallback(array $payload): array
    {
        foreach ([self::MODEL, self::FALLBACK_MODEL] as $model) {
            try {
                [$url, $http] = \App\Ai\Vertex\VertexGemini::request($model, 60);
                $resp = $http->post($url, $payload);

                if (! $resp->successful()) {
                    Log::warning('ExtractIneData: modelo falló', [
                        'model' => $model,
                        'status' => $resp->status(),
                    ]);

                    continue;
                }

                $text = $resp->json('candidates.0.content.parts.0.text');
                if (! is_string($text) || $text === '') {
                    Log::warning('ExtractIneData: respuesta vacía', ['model' => $model]);

                    continue;
                }

                $clean = trim(preg_replace('/```(?:json)?\s*/i', '', $text));
                $decoded = json_decode($clean, true);
                if (! is_array($decoded)) {
                    Log::warning('ExtractIneData: JSON inválido', ['model' => $model]);

                    continue;
                }

                // Sin PHI en logs: solo metadatos del resultado.
                Log::info('ExtractIneData: ok', [
                    'model' => $model,
                    'is_identity_document' => (bool) ($decoded['is_identity_document'] ?? false),
                    'confidence' => $decoded['confidence'] ?? null,
                ]);

                return $this->shape($decoded);
            } catch (\Throwable $e) {
                Log::warning('ExtractIneData: excepción', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        throw new Exception('No se pudo obtener una respuesta válida del modelo de visión.');
    }

    private function shape(array $raw): array
    {
        $str = fn ($key) => isset($raw[$key]) && is_string($raw[$key]) && trim($raw[$key]) !== ''
            ? trim($raw[$key])
            : null;

        $address = null;
        if (isset($raw['address']) && is_array($raw['address'])) {
            $a = $raw['address'];
            $aStr = fn ($key) => isset($a[$key]) && is_string($a[$key]) && trim($a[$key]) !== ''
                ? trim($a[$key])
                : null;
            $address = [
                'street' => $aStr('street'),
                'ext_number' => $aStr('ext_number'),
                'int_number' => $aStr('int_number'),
                'neighborhood' => $aStr('neighborhood'),
                'postal_code' => $aStr('postal_code'),
                'municipality' => $aStr('municipality'),
                'state' => $aStr('state'),
            ];
        }

        return [
            'is_identity_document' => (bool) ($raw['is_identity_document'] ?? false),
            'document_type' => $str('document_type'),
            'curp' => $str('curp'),
            'clave_elector' => $str('clave_elector'),
            'first_name' => $str('first_name'),
            'paternal_last_name' => $str('paternal_last_name'),
            'maternal_last_name' => $str('maternal_last_name'),
            'birth_date' => $str('birth_date'),
            'sex' => $str('sex'),
            'address' => $address,
            'confidence' => isset($raw['confidence']) && is_numeric($raw['confidence'])
                ? max(0.0, min(1.0, (float) $raw['confidence']))
                : 0.0,
        ];
    }
}
