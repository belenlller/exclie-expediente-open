<?php

declare(strict_types=1);

namespace App\Ai\Vertex;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Gateway\Gemini\GeminiGateway;
use Laravel\Ai\Providers\Provider;
use Psr\Http\Message\RequestInterface;

/**
 * Gateway Gemini de laravel/ai sobre Vertex AI. Reusa el gateway oficial
 * (mensajes, tools, streaming, transcripción) y solo cambia el transporte:
 * Bearer OAuth2 de GCP y publishers/google/models/{modelo}. El provider
 * 'gemini' de config/ai.php usa este driver por defecto, así que el MIP,
 * el consultorio y todos los respaldos Gemini quedan en Vertex sin tocar
 * los call sites.
 */
class VertexGeminiGateway extends GeminiGateway
{
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        VertexGemini::assertUsable();

        if (! VertexGemini::enabled()) {
            return parent::client($provider, $timeout);
        }

        return Http::baseUrl($this->baseUrl($provider))
            ->withToken(VertexGemini::accessToken())
            ->timeout($timeout ?? 60)
            ->withRequestMiddleware(fn (RequestInterface $request) => self::withUserRole($request))
            ->withRequestMiddleware(function (RequestInterface $request) {
                $uri = $request->getUri();
                $path = preg_replace_callback(
                    '#/models/([^/:]+):#',
                    fn ($m) => '/models/'.VertexGemini::model($m[1]).':',
                    $uri->getPath(),
                );

                return $request->withUri($uri->withPath($path));
            })
            ->throw();
    }

    /**
     * Vertex exige «role» en cada elemento de «contents»; AI Studio no. laravel/ai lo omite en la
     * transcripción (contents: [{parts: [...]}]) y Vertex responde 400 «Please use a valid role».
     * Solo se completa cuando falta; se decodifica como objetos para conservar los {} vacíos.
     */
    public static function withUserRole(RequestInterface $request): RequestInterface
    {
        $body = (string) $request->getBody();
        if ($body === '' || ! str_contains($body, '"contents"')) {
            return $request;
        }

        $json = json_decode($body);
        if (! is_object($json) || ! isset($json->contents) || ! is_array($json->contents)) {
            return $request;
        }

        $cambio = false;
        foreach ($json->contents as $content) {
            if (is_object($content) && ! isset($content->role)) {
                $content->role = 'user';
                $cambio = true;
            }
        }
        if (! $cambio) {
            return $request;
        }

        $nuevo = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $request->withBody(\GuzzleHttp\Psr7\Utils::streamFor($nuevo))
            ->withHeader('Content-Length', (string) strlen($nuevo));
    }

    protected function baseUrl(Provider $provider): string
    {
        if (! VertexGemini::enabled()) {
            return parent::baseUrl($provider);
        }

        return rtrim(VertexGemini::baseUrl(), '/');
    }
}
