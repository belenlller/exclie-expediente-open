<?php

declare(strict_types=1);

namespace App\Ai\Vertex;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Gateway\Anthropic\AnthropicGateway;
use Laravel\Ai\Providers\Provider;
use Psr\Http\Message\RequestInterface;

/**
 * Gateway Anthropic sobre Vertex AI. Reusa TODO el gateway oficial
 * (mensajes, tools, streaming SSE) y solo cambia el transporte:
 * - Auth: Bearer OAuth2 de GCP en lugar de x-api-key.
 * - URL: publishers/anthropic/models/{model}:rawPredict|streamRawPredict.
 * - Body: anthropic_version dentro del body y sin 'model' (va en la URL).
 */
class VertexAnthropicGateway extends AnthropicGateway
{
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        return Http::baseUrl($this->baseUrl($provider))
            ->withToken(VertexAnthropic::accessToken())
            ->timeout($timeout ?? 120)
            ->withRequestMiddleware(function (RequestInterface $request) {
                $body = json_decode((string) $request->getBody(), true) ?: [];

                $model = $body['model'] ?? 'claude-opus-5-5';
                unset($body['model']);
                $body = self::sanitizeForVertex($body, $model);
                $body['anthropic_version'] = 'vertex-2023-10-16';

                $verb = ! empty($body['stream']) ? 'streamRawPredict' : 'rawPredict';

                $json = json_encode($body, JSON_UNESCAPED_UNICODE);
                $uri = $request->getUri();
                $path = preg_replace('#/messages$#', '/'.$model.':'.$verb, $uri->getPath());

                return $request
                    ->withUri($uri->withPath($path))
                    ->withBody(Utils::streamFor($json))
                    ->withHeader('Content-Length', (string) strlen($json));
            })
            ->throw();
    }

    /**
     * Ajusta el body a lo que Claude en Vertex (proyecto de Google Cloud configurado) acepta,
     * verificado en vivo con claude-opus-5-5 el 2026-09-23:
     * - tool_choice 'tool'/'any' → 400: se degrada a 'auto'. El SDK ya
     *   tolera que el modelo conteste en texto (ParsesTextResponses cae a
     *   json_decode del texto si no hubo tool call estructurada).
     * - output_config.format (structured outputs) bloqueado por política
     *   de la organización: se quita.
     * - temperature/top_p en Opus >= 4.7 → 400: se quitan.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public static function sanitizeForVertex(array $body, string $model): array
    {
        $type = $body['tool_choice']['type'] ?? null;
        if (in_array($type, ['tool', 'any'], true)) {
            $body['tool_choice'] = ['type' => 'auto'];
        }

        unset($body['output_config']);

        if (preg_match('/^claude-(opus-4-[7-9]|opus-[5-9]|sonnet-5|fable|mythos)/', $model)) {
            unset($body['temperature'], $body['top_p']);
        }

        return $body;
    }

    protected function baseUrl(Provider $provider): string
    {
        return VertexAnthropic::baseUrl();
    }
}
