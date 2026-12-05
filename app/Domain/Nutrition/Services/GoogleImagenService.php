<?php

namespace App\Domain\Nutrition\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleImagenService
{
    private ?string $apiKey;

    // Gemini 3 Pro Image Preview — Nano Banana Pro. Best at following complex
    // multi-ingredient prompts and respecting style/composition instructions.
    private string $model = 'gemini-3-pro-image';

    private string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta/models';

    // Usage from the last successful call. Read after generateImage() returns.
    private ?array $lastUsage = null;

    public function __construct()
    {
        // Same Google Generative Language API key as Gemini text.
        $this->apiKey = config('services.google.api_key') ?: config('services.gemini.api_key');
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
     * Generate a homemade, naturalistic photo of a dish or snack.
     *
     * @param  string  $recipeTitle  Recipe name (Spanish).
     * @param  array  $ingredients  List of ingredient names (Spanish).
     * @param  bool  $isSnack  TRUE for snacks (raw ingredients), FALSE for prepared dishes.
     * @return string|null  Public URL of the saved image, or null on failure.
     */
    public function generateImage(string $recipeTitle, array $ingredients, bool $isSnack = false): ?string
    {
        if (empty($this->apiKey)) {
            Log::warning('GoogleImagenService: API key no configurada, omitiendo generación de imagen.');

            return null;
        }

        $prompt = $this->buildPrompt($recipeTitle, $ingredients, $isSnack);

        Log::info('GoogleImagenService: generando imagen', [
            'recipe' => $recipeTitle,
            'model' => $this->model,
            'isSnack' => $isSnack,
            'prompt' => $prompt,
        ]);

        $base64Image = $this->callWithRetries($prompt, $recipeTitle);
        if ($base64Image === null) {
            return null;
        }

        return $this->saveOptimized($base64Image, $recipeTitle);
    }

    /**
     * Positive, descriptive prompt. Gemini 3 follows instructions better than
     * Imagen 4 — no need for long lists of "NO X, NO Y".
     */
    private function buildPrompt(string $recipeTitle, array $ingredients, bool $isSnack): string
    {
        $list = collect($ingredients)->take(5)->implode(', ');

        if ($isSnack) {
            return "Vertical overhead photograph of a homemade snack featuring {$list}, "
                .'arranged loosely on a plain white ceramic plate or a light wooden board. '
                .'Soft natural daylight from a window, no harsh shadows. '
                .'All ingredients raw or freshly prepared, with their real colors and textures clearly visible. '
                .'Casual home kitchen feel — no plating tricks, no garnishes, no packaging, no people. '
                .'Photographic realism, sharp focus on the food, neutral background.';
        }

        return "Overhead photograph of a single serving of {$recipeTitle}, a homemade Mexican dish, "
            ."showing {$list} as the visible main components on the plate. "
            .'Plain white ceramic plate on a simple wooden or stone surface. '
            .'Natural daylight, warm tones, soft shadows. '
            .'Cooked at home — comforting, unpretentious, recognizable. '
            .'No restaurant styling, no chef hands, no packaging, no text, no logos. '
            .'Photographic realism, sharp focus, true-to-life colors.';
    }

    /**
     * Call Gemini 3 Pro Image Preview via generateContent with up to 3 retries.
     * Returns the base64-encoded image bytes, or null if all attempts fail.
     */
    private function callWithRetries(string $prompt, string $recipeTitle): ?string
    {
        $payload = [
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                'temperature' => 0.6,
            ],
        ];

        $this->lastUsage = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $response = Http::timeout(120)
                    ->withHeaders(['Content-Type' => 'application/json', 'x-goog-api-key' => $this->apiKey])
                    ->post("{$this->baseUrl}/{$this->model}:generateContent", $payload);

                if (! $response->successful()) {
                    // Resumen sin el cuerpo (seguimiento 2 de la revisión de seguridad, 2026-11-25).
                    Log::warning('GoogleImagenService: HTTP error', [
                        'attempt' => $attempt,
                        'recipe' => $recipeTitle,
                    ] + \App\Support\ProviderErrorSummary::fromResponse($response));
                    if ($attempt < 3) {
                        sleep(2);
                    }

                    continue;
                }

                $json = $response->json();
                $base64 = $this->extractImageFromResponse($json);
                if ($base64 !== null) {
                    $this->lastUsage = $this->extractUsageFromResponse($json);

                    return $base64;
                }

                Log::warning('GoogleImagenService: respuesta sin imagen', [
                    'attempt' => $attempt,
                    'recipe' => $recipeTitle,
                ]);
                if ($attempt < 3) {
                    sleep(2);
                }
            } catch (\Throwable $e) {
                Log::error('GoogleImagenService: excepción', [
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                    'recipe' => $recipeTitle,
                ]);
                if ($attempt < 3) {
                    sleep(2);
                }
            }
        }

        Log::error('GoogleImagenService: todos los intentos fallaron', ['recipe' => $recipeTitle]);

        return null;
    }

    /**
     * Find the first part with inlineData (image) in the response candidates.
     */
    private function extractImageFromResponse(array $data): ?string
    {
        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        foreach ($parts as $part) {
            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if (is_array($inline) && ! empty($inline['data'])) {
                return $inline['data'];
            }
        }

        return null;
    }

    /**
     * Build the usage payload AiUsageTracker::trackGeminiUsage() expects.
     * Gemini 3 Image responses report input tokens (text prompt) + candidate
     * tokens (IMAGE modality + thinking).
     */
    private function extractUsageFromResponse(array $data): ?array
    {
        $meta = $data['usageMetadata'] ?? null;
        if (! is_array($meta)) {
            return null;
        }

        return [
            'promptTokenCount' => (int) ($meta['promptTokenCount'] ?? 0),
            'candidatesTokenCount' => (int) ($meta['candidatesTokenCount'] ?? 0),
            'thoughtsTokenCount' => (int) ($meta['thoughtsTokenCount'] ?? 0),
            'totalTokenCount' => (int) ($meta['totalTokenCount'] ?? 0),
        ];
    }

    /**
     * Decode, resize to 800px wide, save as JPG q=75 under storage/app/public/recipes/.
     * Returns the public URL.
     */
    private function saveOptimized(string $base64Image, string $recipeTitle): ?string
    {
        try {
            $imageData = base64_decode($base64Image);
            if ($imageData === false || $imageData === '') {
                return null;
            }

            $slug = Str::slug($recipeTitle) ?: 'recipe';
            $filename = "recipes/{$slug}_".now()->timestamp.'.jpg';
            $fullPath = storage_path("app/public/{$filename}");

            $source = imagecreatefromstring($imageData);
            if ($source === false) {
                Log::error('GoogleImagenService: imagecreatefromstring falló', ['recipe' => $recipeTitle]);

                return null;
            }

            $scaled = imagescale($source, 800);
            if ($scaled === false) {
                $scaled = $source;
            }

            $directory = dirname($fullPath);
            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            imagejpeg($scaled, $fullPath, 75);
            imagedestroy($source);
            if ($scaled !== $source) {
                imagedestroy($scaled);
            }

            $publicUrl = "/storage/{$filename}";
            Log::info('GoogleImagenService: imagen guardada', ['recipe' => $recipeTitle, 'url' => $publicUrl]);

            return $publicUrl;
        } catch (\Throwable $e) {
            Log::error('GoogleImagenService: error guardando imagen', [
                'recipe' => $recipeTitle,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
