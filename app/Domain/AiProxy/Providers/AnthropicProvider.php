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

final class AnthropicProvider implements AiProviderContract
{
    private const API_URL = 'https://api.anthropic.com/v1/messages';
    private const API_VERSION = '2023-06-01';
    private const TIMEOUT_SECONDS = 60;
    private const STREAM_TIMEOUT_SECONDS = 120;
    private const DEFAULT_MAX_TOKENS = 8192;

    /**
     * $useVertex: Claude por Vertex AI (PHI dentro del contrato de Google
     * Cloud, config/ai_phi.php). La API directa solo con respaldo explícito.
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly bool $useVertex = false,
    ) {}

    /**
     * URL + encabezados + body según el transporte (directo o Vertex).
     *
     * @return array{0: string, 1: array<string, string>, 2: array<string, mixed>}
     */
    private function transport(array $payload): array
    {
        if (! $this->useVertex) {
            return [self::API_URL, [
                'x-api-key' => $this->apiKey,
                'anthropic-version' => self::API_VERSION,
                'content-type' => 'application/json',
            ], $payload];
        }

        $model = $payload['model'];
        unset($payload['model']);
        $payload = \App\Ai\Vertex\VertexAnthropicGateway::sanitizeForVertex($payload, $model);
        $payload['anthropic_version'] = 'vertex-2023-10-16';
        $verb = ! empty($payload['stream']) ? 'streamRawPredict' : 'rawPredict';

        return [
            \App\Ai\Vertex\VertexAnthropic::baseUrl()."/{$model}:{$verb}",
            [
                'Authorization' => 'Bearer '.\App\Ai\Vertex\VertexAnthropic::accessToken(),
                'content-type' => 'application/json',
            ],
            $payload,
        ];
    }

    public function complete(AiRequestDTO $request): AiResponseDTO
    {
        $model = AiModel::where('slug', $request->modelSlug)->firstOrFail();
        $startTime = microtime(true);

        try {
            [$url, $headers, $payload] = $this->transport($this->buildPayload($request, $model));

            $response = Http::withHeaders($headers)
                ->timeout(self::TIMEOUT_SECONDS)
                ->post($url, $payload);

            $responseTimeMs = (int) ((microtime(true) - $startTime) * 1000);

            if (! $response->successful()) {
                // Sin el cuerpo, ni en el log ni en la excepción (que también acaba en el log): puede repetir texto
                // clínico de la petición. Estado, tipo de error e id de petición bastan para diagnosticar.
                Log::error('Anthropic API error', ProviderErrorSummary::fromResponse($response) + [
                    'model' => $model->model_string,
                ]);
                throw new AiProviderException(
                    'Anthropic API returned '.ProviderErrorSummary::describe($response)
                );
            }

            $data = $response->json();
            $usage = AiUsageDTO::fromAnthropic($data);

            $content = collect($data['content'] ?? [])
                ->where('type', 'text')
                ->pluck('text')
                ->implode("\n");

            return new AiResponseDTO(
                content: $content,
                usage: $usage,
                modelUsed: $data['model'] ?? $model->model_string,
                providerSlug: $this->providerSlug(),
                responseTimeMs: $responseTimeMs,
                finishReason: $data['stop_reason'] ?? null,
                rawResponse: $data,
            );
        } catch (AiProviderException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $responseTimeMs = (int) ((microtime(true) - $startTime) * 1000);
            Log::error('Anthropic provider error', [
                'error' => $e->getMessage(),
                'model' => $request->modelSlug,
            ]);
            throw new AiProviderException(
                "Error calling Anthropic: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    public function stream(AiRequestDTO $request): Generator
    {
        $model = AiModel::where('slug', $request->modelSlug)->firstOrFail();
        $startTime = microtime(true);
        $payload = $this->buildPayload($request, $model);
        $payload['stream'] = true;

        $inputTokens = 0;
        $outputTokens = 0;
        $fullContent = '';

        try {
            [$url, $headers, $payload] = $this->transport($payload);

            $response = Http::withHeaders($headers)
                ->timeout(self::STREAM_TIMEOUT_SECONDS)
                ->withOptions(['stream' => true])
                ->post($url, $payload);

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
                    if ($jsonStr === '[DONE]') {
                        continue;
                    }

                    $event = json_decode($jsonStr, true);
                    if (! $event) {
                        continue;
                    }

                    $type = $event['type'] ?? '';

                    if ($type === 'message_start') {
                        $inputTokens = $event['message']['usage']['input_tokens'] ?? 0;
                    }

                    if ($type === 'content_block_delta') {
                        $text = $event['delta']['text'] ?? '';
                        $fullContent .= $text;
                        yield $text;
                    }

                    if ($type === 'message_delta') {
                        $outputTokens = $event['usage']['output_tokens'] ?? 0;
                    }
                }
            }

            $responseTimeMs = (int) ((microtime(true) - $startTime) * 1000);

            return new AiResponseDTO(
                content: $fullContent,
                usage: new AiUsageDTO($inputTokens, $outputTokens),
                modelUsed: $model->model_string,
                providerSlug: $this->providerSlug(),
                responseTimeMs: $responseTimeMs,
                finishReason: 'end_turn',
            );
        } catch (\Throwable $e) {
            throw new AiProviderException(
                "Error streaming Anthropic: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    public function providerSlug(): string
    {
        return 'anthropic';
    }

    public function healthCheck(): bool
    {
        try {
            $response = Http::withHeaders([
                'x-api-key' => $this->apiKey,
                'anthropic-version' => self::API_VERSION,
            ])->timeout(5)->post(self::API_URL, [
                // Haiku 4.5: el modelo vigente más barato para un ping.
                // (claude-sonnet-4-20250514 fue retirado el 2026-06-15 → 404)
                'model' => 'claude-haiku-4-5',
                'max_tokens' => 10,
                'messages' => [['role' => 'user', 'content' => 'ping']],
            ]);

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Construir payload para la API de Anthropic.
     * Anthropic usa system como parámetro top-level, no como mensaje.
     */
    private function buildPayload(AiRequestDTO $request, AiModel $model): array
    {
        $systemPrompt = $request->systemPrompt;
        $messages = [];

        foreach ($request->messages as $msg) {
            if ($msg['role'] === 'system') {
                $systemPrompt = $msg['content'];

                continue;
            }
            $messages[] = $msg;
        }

        $payload = [
            'model' => $model->model_string,
            'messages' => $messages,
            'max_tokens' => $request->maxTokens ?? self::DEFAULT_MAX_TOKENS,
        ];

        // Opus 4.7+/Opus 5/Sonnet 5/Fable RECHAZAN parámetros de sampling
        // (400 invalid_request_error). Solo enviar temperature a modelos
        // que aún lo aceptan, y solo si viene definido.
        $rejectsSampling = (bool) preg_match(
            '/^claude-(opus-4-[78]|opus-5|sonnet-5|fable|mythos)/',
            $model->model_string
        );
        if ($request->temperature !== null && ! $rejectsSampling) {
            $payload['temperature'] = $request->temperature;
        }

        if ($systemPrompt) {
            $payload['system'] = $systemPrompt;
        }

        if (! empty($request->providerExtras)) {
            $payload = array_merge($payload, $request->providerExtras);
        }

        return $payload;
    }
}
