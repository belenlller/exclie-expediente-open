<?php

namespace App\Domain\Clinical\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PacsIntegrationService
{
    /**
     * Parse the shared link to extract credentials and study ID.
     */
    public function parseLink(string $url): array
    {
        $parsedUrl = parse_url($url);
        parse_str($parsedUrl['query'] ?? '', $queryParams);

        $studyId = $queryParams['studyId'] ?? null;
        $encodedAuth = $queryParams['ac'] ?? null;

        if (! $studyId || ! $encodedAuth) {
            throw new Exception('URL inválida: Faltan parámetros studyId o ac.');
        }

        // Decode credentials (base64)
        $decodedAuth = base64_decode($encodedAuth);
        parse_str($decodedAuth, $authParams);

        return [
            'study_id' => $studyId,
            'base_url' => $parsedUrl['scheme'].'://'.$parsedUrl['host'],
            'username' => $authParams['user'] ?? null,
            'password' => $authParams['password'] ?? null,
            'extra_validation' => $authParams['extra_validation'] ?? null,
        ];
    }

    /**
     * Attempt to download the DICOM study.
     */
    public function downloadStudy(string $url, string $destinationPath): string
    {
        $info = $this->parseLink($url);
        $baseUrl = $info['base_url'];
        $studyId = $info['study_id'];
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);

        // Construct standard WADO/API URL patterns for this viewer (Evacenter/Eden)
        // We attempt to hit the API endpoint that typically serves the zip/iso

        // Pattern 1: Direct archive download
        // https://pacs.evacenter.com/v2/api/studies/{id}/archive
        $apiUrl = "{$baseUrl}/v2/api/studies/{$studyId}/archive";

        // Often requires login cookie or basic auth.
        // Logic: Try Basic Auth first, then Form Login if needed.

        Log::info("Attempting to download DICOM from: $apiUrl");

        $response = Http::timeout(300)
            ->withBasicAuth($info['username'], $info['password'])
            ->get($apiUrl);

        if ($response->successful()) {
            Storage::disk('local')->put($destinationPath, $response->body());

            return $destinationPath;
        }

        // If basic auth fails, try typical POST login then download
        $loginUrl = "{$baseUrl}/v2/api/auth/login";
        $loginResponse = Http::post($loginUrl, [
            'username' => $info['username'],
            'password' => $info['password'],
            'extra' => $info['extra_validation'], // Guessing field name
        ]);

        if ($loginResponse->successful()) {
            $cookies = $loginResponse->cookies();
            $downloadResponse = Http::timeout(300)
                ->withCookies($cookies, $host)
                ->get($apiUrl);

            if ($downloadResponse->successful()) {
                Storage::disk('local')->put($destinationPath, $downloadResponse->body());

                return $destinationPath;
            }
        }

        // If automatic download fails, throw error but log details
        throw new Exception('No se pudo descargar el estudio. Código: '.$response->status());
    }
}
