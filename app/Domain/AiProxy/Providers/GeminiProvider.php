<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Providers;

use App\Domain\AiProxy\Contracts\AiProviderContract;
use App\Domain\AiProxy\DTOs\AiRequestDTO;
use App\Domain\AiProxy\DTOs\AiResponseDTO;
use App\Domain\AiProxy\DTOs\AiUsageDTO;
use App\Domain\AiProxy\Exceptions\AiProviderException;
use App\Models\AiModel;
use App\Support\ProviderErrorSummary;
use Generator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class GeminiProvider implements AiProviderContract
{
    private const DEVELOPER_API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models';
    private const TIMEOUT_SECONDS = 60;
    private const STREAM_TIMEOUT_SECONDS = 120;
    private const DEFAULT_MAX_TOKENS = 8192;

    public function __construct(
        private readonly string $apiKey,
        private readonly bool $useVertexAi = false,
        private readonly ?string $vertexProject = null,
        private readonly ?string $vertexRegion = null,
    ) {}

    public function complete(AiRequestDTO $request): AiResponseDTO
    {
        $model = AiModel::where('slug', $request->modelSlug)->firstOrFail();
        $startTime = microtime(true);

        try {
            $url = $this->buildUrl($model->model_string, 'generateContent');
            $payload = $this->buildPayload($request, $model);

            $httpRequest = Http::withHeaders(['content-type' => 'application/json'])
                ->timeout(self::TIMEOUT_SECONDS);

            if (! $this->useVertexAi) {
                $httpRequest = $httpRequest->withHeaders(['x-goog-api-key' => $this->apiKey]);
            } else {
                $httpRequest = $httpRequest->withToken(\App\Ai\Vertex\VertexGemini::accessToken());
            }

            $response = $httpRequest->post($url, $payload);
            $responseTimeMs = (int) ((microtime(true) - $startTime) * 1000);

            if (! $response->successful()) {
                // Sin el cuerpo, ni en el log ni en la excepción (que también acaba en el log): puede repetir texto
                // clínico de la petición. Estado, tipo de error e id de petición bastan para diagnosticar.
                Log::error('Gemini API error', ProviderErrorSummary::fromResponse($response) + [
                    'model' => $model->model_string,
                ]);
                throw new AiProviderException(
                    'Gemini API returned '.ProviderErrorSummary::describe($response)
                );
            }

            $data = $response->json();
            $usage = AiUsageDTO::fromGemini($data);

            $content = '';
            $candidates = $data['candidates'] ?? [];
            if (! empty($candidates)) {
                $parts = $candidates[0]['content']['parts'] ?? [];
                $content = collect($parts)
                    ->whereNotNull('text')
                    ->pluck('text')
                    ->implode("\n");
            }

            $finishReason = $candidates[0]['finishReason'] ?? null;

            return new AiResponseDTO(
                content: $content,
                usage: $usage,
                modelUsed: $model->model_string,
                providerSlug: $this->providerSlug(),
                responseTimeMs: $responseTimeMs,
                finishReason: $finishReason,
                rawResponse: $data,
            );
        } catch (AiProviderException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $responseTimeMs = (int) ((microtime(true) - $startTime) * 1000);
            Log::error('Gemini provider error', [
                'error' => $e->getMessage(),
                'model' => $request->modelSlug,
            ]);
            throw new AiProviderException(
                "Error calling Gemini: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    public function stream(AiRequestDTO $request): Generator
    {
        $model = AiModel::where('slug', $request->modelSlug)->firstOrFail();
        $startTime = microtime(true);

        // alt=sse también en Vertex: sin él responde un arreglo JSON y el
        // parser de abajo (líneas "data: ") no ve nada.
        $url = $this->buildUrl($model->model_string, 'streamGenerateContent').'?alt=sse';

        $payload = $this->buildPayload($request, $model);
        $fullContent = '';
        $lastUsage = new AiUsageDTO(0, 0);

        try {
            $httpRequest = Http::withHeaders(['content-type' => 'application/json'])
                ->timeout(self::STREAM_TIMEOUT_SECONDS)
                ->withOptions(['stream' => true]);

            if ($this->useVertexAi) {
                $httpRequest = $httpRequest->withToken(\App\Ai\Vertex\VertexGemini::accessToken());
            } else {
                $httpRequest = $httpRequest->withHeaders(['x-goog-api-key' => $this->apiKey]);
            }

            $response = $httpRequest->post($url, $payload);
            $body = $response->getBody();

            while (! $body->eof()) {
                $line = trim($body->read(8192));
                if (empty($line)) {
                    continue;
                }

                foreach (explode("\n", $line) as $singleLine) {
                    if (! str_starts_with($singleLine, 'data: ')) {
                        continue;
                    }

                    $jsonStr = substr($singleLine, 6);
                    $chunk = json_decode($jsonStr, true);
                    if (! $chunk) {
                        continue;
                    }

                    $candidates = $chunk['candidates'] ?? [];
                    if (! empty($candidates)) {
                        $parts = $candidates[0]['content']['parts'] ?? [];
                        foreach ($parts as $part) {
                            if (isset($part['text'])) {
                                $fullContent .= $part['text'];
                                yield $part['text'];
                            }
                        }
                    }

                    if (isset($chunk['usageMetadata'])) {
                        $lastUsage = AiUsageDTO::fromGemini($chunk);
                    }
                }
            }

            $responseTimeMs = (int) ((microtime(true) - $startTime) * 1000);

            return new AiResponseDTO(
                content: $fullContent,
                usage: $lastUsage,
                modelUsed: $model->model_string,
                providerSlug: $this->providerSlug(),
                responseTimeMs: $responseTimeMs,
                finishReason: 'stop',
            );
        } catch (\Throwable $e) {
            throw new AiProviderException(
                "Error streaming Gemini: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    public function providerSlug(): string
    {
        return 'google';
    }

    public function healthCheck(): bool
    {
        try {
            $url = self::DEVELOPER_API_BASE.'/gemini-3.8-flash:generateContent';
            $response = Http::timeout(15)->withHeaders(['x-goog-api-key' => $this->apiKey])->post($url, [
                'contents' => [['parts' => [['text' => 'ping']]]],
                'generationConfig' => ['maxOutputTokens' => 10],
            ]);

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function buildUrl(string $modelString, string $method): string
    {
        // Vertex: proyecto/región de config/ai_phi.php (antes usaba la API
        // key como Bearer y nunca funcionó).
        if ($this->useVertexAi) {
            return \App\Ai\Vertex\VertexGemini::url($modelString, $method);
        }

        return self::DEVELOPER_API_BASE."/{$modelString}:{$method}";
    }

    /**
     * Construir payload en formato Gemini.
     * Gemini usa systemInstruction en vez de role system,
     * y los roles son "user" y "model" (no "assistant").
     */
    private function buildPayload(AiRequestDTO $request, AiModel $model): array
    {
        $payload = [
            'generationConfig' => [
                'temperature' => $request->temperature,
                'maxOutputTokens' => $request->maxTokens ?? self::DEFAULT_MAX_TOKENS,
            ],
        ];

        $systemPrompt = $request->systemPrompt;
        $contents = [];

        foreach ($request->messages as $msg) {
            if ($msg['role'] === 'system') {
                $systemPrompt = $msg['content'];

                continue;
            }

            $contents[] = [
                'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg['content']]],
            ];
        }

        if ($systemPrompt) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]],
            ];
        }

        $payload['contents'] = $contents;

        if (! empty($request->providerExtras)) {
            $payload = array_merge($payload, $request->providerExtras);
        }

        return $payload;
    }
}
