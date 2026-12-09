<?php

namespace App\Domain\Identity\Services;

use App\Models\CurpValidation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VerificamexCurpService
{
    public function __construct(
        private readonly ?string $token = null,
        private readonly ?string $baseUrl = null,
    ) {}

    /**
     * Valida un CURP contra RENAPO vía Verificamex.
     *
     * Retorna:
     *   status: 'valid' | 'invalid' | 'error'
     *   citizen: array|null — datos RENAPO parseados (nombres, apellidos, sexo, fecha_nac, etc.)
     *   message: string — mensaje de RENAPO o error
     *   raw: array — respuesta completa
     */
    public function validate(string $curp): array
    {
        $curp = strtoupper(trim($curp));

        if (! CurpValidator::isValid($curp)) {
            return [
                'status' => 'invalid',
                'citizen' => null,
                'message' => 'La CURP no tiene la estructura oficial o su dígito verificador no corresponde',
                'raw' => null,
            ];
        }

        $token = $this->token ?? config('services.verificamex.token');
        $baseUrl = rtrim($this->baseUrl ?? config('services.verificamex.base_url', 'https://api.verificamex.com'), '/');

        if (empty($token)) {
            return [
                'status' => 'error',
                'citizen' => null,
                'message' => 'Servicio de validación no configurado',
                'raw' => null,
            ];
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->post("{$baseUrl}/identity/v1/scraping/renapo", [
                    'curp' => $curp,
                ]);

            $raw = $response->json();

            if (! $response->successful()) {
                return [
                    'status' => 'error',
                    'citizen' => null,
                    'message' => $raw['message'] ?? 'Error HTTP '.$response->status(),
                    'raw' => $raw,
                ];
            }

            $data = $raw['data']['citizen'] ?? null;
            $isValid = ($data['status'] ?? false) === true && ! empty($data['registros']);

            if (! $isValid) {
                return [
                    'status' => 'invalid',
                    'citizen' => null,
                    'message' => $data['mensaje'] ?? 'CURP no encontrado en RENAPO',
                    'raw' => $raw,
                ];
            }

            return [
                'status' => 'valid',
                'citizen' => $this->citizenFromRecord($data['registros'][0], $curp),
                'message' => $data['mensaje'] ?? 'CURP válida',
                'raw' => $raw,
            ];
        } catch (\Throwable $e) {
            // Sin la CURP en el log (dato personal; revisión de seguridad 2026-11-23).
            Log::warning('Verificamex CURP validation failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'error',
                'citizen' => null,
                'message' => 'No se pudo contactar el servicio de validación',
                'raw' => null,
            ];
        }
    }

    /**
     * Datos oficiales de una validación ya guardada en `curp_validations`, para aplicarlos al expediente sin tomar nada
     * del navegador. Salen de la respuesta de Verificamex que quedó como evidencia; se leen igual
     * que en validate(). Sin respuesta guardada o sin registro válido no hay datos que aplicar.
     *
     * @return array<string,mixed>|null
     */
    public function citizenFromValidation(CurpValidation $validation): ?array
    {
        if ($validation->status !== 'valid' || ! is_array($validation->response)) {
            return null;
        }

        $data = $validation->response['data']['citizen'] ?? null;
        if (! is_array($data) || ($data['status'] ?? false) !== true || ! is_array($data['registros'][0] ?? null)) {
            return null;
        }

        return $this->citizenFromRecord($data['registros'][0], strtoupper((string) $validation->curp));
    }

    /** @return array<string,mixed> */
    private function citizenFromRecord(array $r, string $curp): array
    {
        return [
            'curp' => $r['curp'] ?? $curp,
            'first_name' => $r['nombres'] ?? null,
            'paternal_last_name' => $r['primerApellido'] ?? null,
            'maternal_last_name' => $r['segundoApellido'] ?? null,
            'sex' => $this->mapSex($r['sexo'] ?? null),
            'birth_date' => $r['fechaNacimiento'] ?? null,
            'nationality' => $r['nacionalidad'] ?? null,
            'birth_state' => $r['entidad'] ?? null,
            'birth_state_code' => $r['claveEntidad'] ?? null,
            'status_curp' => $r['statusCurp'] ?? null,
            'status_curp_desc' => $r['statusCurpDesc'] ?? null,
        ];
    }

    private function mapSex(?string $sexo): ?string
    {
        return match (strtolower($sexo ?? '')) {
            'hombre', 'h', 'm (masculino)' => 'M',
            'mujer', 'm', 'f' => 'F',
            default => null,
        };
    }
}
