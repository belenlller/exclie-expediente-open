<?php

declare(strict_types=1);

namespace App\Ai\Vertex;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Claude (Anthropic) servido por Vertex AI Model Garden — se cobra al
 * billing de Google Cloud, sin créditos de console.anthropic.com.
 * Token OAuth2 con el mismo patrón de MedGemmaRadiologyService.
 */
class VertexAnthropic
{
    public static function project(): ?string
    {
        return config('ai.providers.vertex-anthropic.project') ?: null;
    }

    public static function region(): string
    {
        return config('ai.providers.vertex-anthropic.region', 'global');
    }

    /**
     * Base de publishers/anthropic/models (el modelo + :rawPredict los
     * agrega el middleware del gateway).
     */
    public static function baseUrl(): string
    {
        // El endpoint 'global' no lleva prefijo regional en el host.
        $host = self::region() === 'global'
            ? 'aiplatform.googleapis.com'
            : self::region().'-aiplatform.googleapis.com';

        return sprintf(
            'https://%s/v1/projects/%s/locations/%s/publishers/anthropic/models',
            $host,
            self::project(),
            self::region(),
        );
    }

    /**
     * Token OAuth2 scope cloud-platform, cacheado 50 min (expiran en 60).
     */
    public static function accessToken(): string
    {
        return cache()->remember('residente.vertex_token', 3000, function () {
            $credentialsPath = config('services.google_healthcare.credentials_path');

            $client = new \Google\Client;
            if ($credentialsPath && file_exists(base_path($credentialsPath))) {
                $client->setAuthConfig(base_path($credentialsPath));
            } elseif ($credentialsPath && file_exists($credentialsPath)) {
                $client->setAuthConfig($credentialsPath);
            }
            $client->addScope('https://www.googleapis.com/auth/cloud-platform');
            $client->setApplicationName('Exclie Residente');
            $client->fetchAccessTokenWithAssertion();

            return $client->getAccessToken()['access_token'] ?? '';
        });
    }

    /**
     * ¿Claude responde vía Vertex? Probe de 1 token cacheado 1 hora.
     */
    public static function available(string $model = 'claude-opus-5-5'): bool
    {
        if (! self::project()) {
            return false;
        }

        return (bool) cache()->remember('residente.vertex_anthropic_ok', 3600, function () use ($model) {
            try {
                $resp = Http::timeout(15)
                    ->withToken(self::accessToken())
                    ->post(self::baseUrl()."/{$model}:rawPredict", [
                        'anthropic_version' => 'vertex-2023-10-16',
                        'max_tokens' => 1,
                        'messages' => [['role' => 'user', 'content' => 'ping']],
                    ]);

                if (! $resp->successful()) {
                    Log::warning('VertexAnthropic: probe falló', ['status' => $resp->status(), 'body' => mb_substr($resp->body(), 0, 200)]);
                }

                return $resp->successful();
            } catch (\Throwable $e) {
                Log::warning('VertexAnthropic: probe excepción', ['error' => $e->getMessage()]);

                return false;
            }
        });
    }
}
