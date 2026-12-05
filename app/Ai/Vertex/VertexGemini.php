<?php

declare(strict_types=1);

namespace App\Ai\Vertex;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gemini servido por Vertex AI (billing y contrato de Google Cloud).
 * Punto ÚNICO para toda llamada a Gemini que lleve datos de pacientes
 * (config/ai_phi.php). La API directa (GEMINI_API_KEY) solo se usa si
 * Vertex no está configurado Y el respaldo directo está encendido.
 */
class VertexGemini
{
    public static function project(): ?string
    {
        return config('ai_phi.vertex.project') ?: null;
    }

    public static function region(): string
    {
        return (string) config('ai_phi.vertex.gemini_region', 'global');
    }

    public static function enabled(): bool
    {
        return (bool) config('ai_phi.vertex.enabled', true) && self::project() !== null;
    }

    /**
     * ¿Se permite caer a la API directa con PHI? Solo con Vertex apagado o
     * sin proyecto Y AI_PHI_ALLOW_DIRECT_API=true.
     */
    public static function directFallbackAllowed(): bool
    {
        return ! self::enabled()
            && (bool) config('ai_phi.allow_direct_fallback', false)
            && ! empty(config('services.gemini.api_key'));
    }

    /**
     * Lanza si no hay forma permitida de mandar PHI a Gemini.
     */
    public static function assertUsable(): void
    {
        if (! self::enabled() && ! self::directFallbackAllowed()) {
            throw new RuntimeException('La IA clínica no está disponible: Vertex AI no está configurado.');
        }
    }

    /**
     * Base hasta publishers/google/ (con diagonal final): las librerías
     * agregan "models/{modelo}:{método}".
     */
    public static function baseUrl(): string
    {
        $host = self::region() === 'global'
            ? 'aiplatform.googleapis.com'
            : self::region().'-aiplatform.googleapis.com';

        return sprintf(
            'https://%s/v1/projects/%s/locations/%s/publishers/google/',
            $host,
            self::project(),
            self::region(),
        );
    }

    /**
     * Traduce un ID de AI Studio al nombre que tiene en Vertex.
     */
    public static function model(string $model): string
    {
        $model = preg_replace('#^models/#', '', $model);

        return (string) (config('ai_phi.vertex.model_aliases', [])[$model] ?? $model);
    }

    public static function url(string $model, string $method = 'generateContent'): string
    {
        return self::baseUrl().'models/'.self::model($model).':'.$method;
    }

    /**
     * Mismo token OAuth2 (cloud-platform) que Claude en Vertex.
     */
    public static function accessToken(): string
    {
        return VertexAnthropic::accessToken();
    }

    /**
     * URL + cliente HTTP para un generateContent con PHI. Respeta la
     * política: Vertex, o API directa solo si está explícitamente permitida.
     *
     * @return array{0: string, 1: PendingRequest}
     */
    public static function request(string $model, int $timeout = 60, string $method = 'generateContent'): array
    {
        self::assertUsable();

        if (self::enabled()) {
            return [self::url($model, $method), Http::timeout($timeout)->withToken(self::accessToken())];
        }

        $model = preg_replace('#^models/#', '', $model);

        return [
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:{$method}",
            Http::timeout($timeout)->withHeaders(['x-goog-api-key' => (string) config('services.gemini.api_key')]),
        ];
    }

    /**
     * Encabezados cURL equivalentes (servicios que usan curl_* directo).
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function curlRequest(string $model, string $method = 'generateContent'): array
    {
        self::assertUsable();

        if (self::enabled()) {
            return [self::url($model, $method), ['Content-Type: application/json', 'Authorization: Bearer '.self::accessToken()]];
        }

        $model = preg_replace('#^models/#', '', $model);

        return [
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:{$method}",
            ['Content-Type: application/json', 'x-goog-api-key: '.config('services.gemini.api_key')],
        ];
    }

    /**
     * Cliente google-gemini-php apuntando a Vertex. La librería arma
     * "{base}models/{modelo}:generateContent", así que solo cambian la base
     * y la autenticación. Los alias de modelo los resuelve cada servicio con
     * model() al construir su lista de candidatos.
     */
    public static function geminiPhpClient(): \Gemini\Client
    {
        self::assertUsable();

        if (! self::enabled()) {
            return \Gemini::client((string) config('services.gemini.api_key'));
        }

        return \Gemini::factory()
            ->withBaseUrl(self::baseUrl())
            ->withHttpHeader('Authorization', 'Bearer '.self::accessToken())
            ->make();
    }
}
