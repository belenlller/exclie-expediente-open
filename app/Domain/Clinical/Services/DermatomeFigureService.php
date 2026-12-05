<?php

namespace App\Domain\Clinical\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Genera la figura anatómica de los mapas de dermatomas con Nano Banana Pro
 * (Gemini 3 Pro Image), a partir de NUESTRA silueta paramétrica.
 *
 * La clave del diseño: no le pedimos "un mapa de dermatomas" —le pedimos
 * re-renderizar una silueta concreta preservando su contorno. Así la geometría
 * clínica sigue siendo la fuente de verdad y la imagen es solo la piel bonita
 * que va debajo. Lo que devuelve se MIDE contra la silueta de control (IoU)
 * antes de publicarse; nada se acepta a ojo.
 *
 * Sigue la forma de GoogleImagenService (módulo de nutrición), que ya usa este
 * modelo en producción. No lo extiende porque aquél tiene API con forma de
 * receta y vive en otro dominio.
 */
class DermatomeFigureService
{
    private ?string $apiKey;

    private string $model = 'gemini-3-pro-image';

    private string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta/models';

    private ?array $lastUsage = null;

    public function __construct()
    {
        // GEMINI_API_KEY primero: es la llave canónica de Gemini y la única que
        // existe en prod. GOOGLE_API_KEY se usa para otras APIs de Google (Places,
        // Custom Search) y no siempre tiene habilitada la Generative Language API
        // — con ese orden invertido el servicio fallaba con API_KEY_INVALID.
        $this->apiKey = config('services.gemini.api_key') ?: config('services.google.api_key');
    }

    public function isConfigured(): bool
    {
        return ! empty($this->apiKey);
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getLastUsage(): ?array
    {
        return $this->lastUsage;
    }

    /**
     * @param  string  $silhouettePng  PNG binario: cuerpo blanco sobre negro.
     * @return string|null  PNG en base64, o null si falló tras los reintentos.
     */
    public function renderFromSilhouette(string $silhouettePng, string $figure, string $view, int $attempts = 3): ?string
    {
        if (! $this->isConfigured()) {
            Log::warning('DermatomeFigureService: falta la API key, no se genera figura.');

            return null;
        }

        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => $this->buildPrompt($figure, $view)],
                    ['inlineData' => [
                        'mimeType' => 'image/png',
                        'data' => base64_encode($silhouettePng),
                    ]],
                ],
            ]],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                // Baja: queremos fidelidad estructural, no creatividad.
                'temperature' => 0.25,
            ],
        ];

        $this->lastUsage = null;

        for ($intento = 1; $intento <= $attempts; $intento++) {
            try {
                $res = Http::timeout(180)
                    ->withHeaders(['Content-Type' => 'application/json', 'x-goog-api-key' => $this->apiKey])
                    ->post("{$this->baseUrl}/{$this->model}:generateContent", $payload);

                if (! $res->successful()) {
                    // Resumen sin el cuerpo (seguimiento 2 de la revisión de seguridad, 2026-11-25).
                    Log::warning('DermatomeFigureService: HTTP error', [
                        'intento' => $intento,
                        'figura' => "{$figure}-{$view}",
                    ] + \App\Support\ProviderErrorSummary::fromResponse($res));
                    if ($intento < $attempts) {
                        sleep(2);
                    }

                    continue;
                }

                $json = $res->json();
                $this->capturarUso($json);
                $b64 = $this->extraerImagen($json);

                if ($b64 !== null) {
                    return $b64;
                }

                Log::warning('DermatomeFigureService: respuesta sin imagen', [
                    'intento' => $intento, 'figura' => "{$figure}-{$view}",
                ]);
            } catch (\Throwable $e) {
                Log::warning('DermatomeFigureService: excepción', [
                    'intento' => $intento, 'figura' => "{$figure}-{$view}",
                    'error' => $e->getMessage(),
                ]);
            }

            if ($intento < $attempts) {
                sleep(2);
            }
        }

        return null;
    }

    /**
     * Prompt en inglés a propósito: los modelos de imagen siguen instrucciones
     * estructurales mucho mejor en inglés. Excepción consciente a la regla de
     * "todo en español" del proyecto.
     *
     * Los tres bloques son deliberados:
     *  1. restricción estructural absoluta (el contorno manda),
     *  2. estilo de atlas médico con anatomía de superficie,
     *  3. negación explícita y repetida de bandas/números/texto — a un modelo
     *     al que le mencionas "dermatomas" le encanta dibujar sus propias
     *     franjas de colores, y el médico vería DOS mapas contradictorios
     *     superpuestos: el generado y el nuestro.
     */
    public function buildPrompt(string $figure, string $view): string
    {
        $frontBack = $view === 'anterior' ? 'front' : 'back';
        $sexo = $figure === 'female' ? 'female' : 'male';
        $superficie = $view === 'anterior'
            ? 'the collarbones, the sternum, the costal margin, the navel and the iliac crests'
            : 'the shoulder blades, the spinal groove, the gluteal fold and the calves';

        return <<<PROMPT
        You are given a reference image: a plain white human body silhouette on a black background, {$frontBack} view, standing in the anatomical position — arms slightly abducted and hanging down, palms forward, legs together.

        Re-render this exact silhouette as a clean medical-textbook anatomical illustration of an adult {$sexo} human body, {$view} view.

        ABSOLUTE STRUCTURAL CONSTRAINT — this is the most important instruction: the outline of the body in your output must coincide with the outline of the white shape in the reference image, pixel for pixel. Do not restyle the pose. Do not change the total height, the shoulder, hip or limb widths, the arm abduction angle, the head position, or where the wrists and ankles end. Do not rotate, crop, zoom, mirror or re-centre the figure. Keep the same canvas proportions and the same empty margin around the body.

        Inside that outline, render smooth, evenly lit skin with soft shading that suggests surface anatomy only: {$superficie}. Neutral, warm, desaturated skin tone. Plain neutral underwear. Bare feet. One clean dark contour line around the body.

        Background: flat, uniform, very light neutral grey. No gradient, no floor, no cast shadow, no vignette.

        The head is a plain neutral shape with a calm, featureless face and short hair that does not fall over the shoulders.

        Absolutely no dermatome bands, no coloured regions, no segmentation lines, no grid, no arrows, no leader lines, no labels, no numbers, no letters, no text of any kind anywhere in the image, no watermark, no logo, no border, no frame, no tattoos, no scars, no jewellery, no medical devices.

        Style: flat clinical illustration. Not a photograph, not a 3D render, not a cartoon. Neutral and professional — suitable to appear inside a patient's medical record.
        PROMPT;
    }

    private function extraerImagen(array $json): ?string
    {
        foreach ($json['candidates'][0]['content']['parts'] ?? [] as $part) {
            $data = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
            if ($data) {
                return $data;
            }
        }

        return null;
    }

    private function capturarUso(array $json): void
    {
        $u = $json['usageMetadata'] ?? null;
        if (! $u) {
            return;
        }

        $this->lastUsage = [
            'promptTokenCount' => $u['promptTokenCount'] ?? 0,
            'candidatesTokenCount' => $u['candidatesTokenCount'] ?? 0,
            'thoughtsTokenCount' => $u['thoughtsTokenCount'] ?? 0,
            'totalTokenCount' => $u['totalTokenCount'] ?? 0,
        ];
    }
}
