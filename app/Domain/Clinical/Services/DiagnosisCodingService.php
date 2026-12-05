<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Ai\Vertex\VertexAnthropic;
use App\Models\MedicalCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Codificación CIE compartida (auditoría calidad 2026-10-02: solo 33 % de las consultas tenía Dx
 * codificado; 91 % de una médica lo escribía solo en "Análisis").
 *
 *  - Verificación de códigos contra medical_catalogs (CIE-10 14,498 / CIE-11 34,680). CIE-10 se guarda
 *    SIN punto en el catálogo (D259) y se muestra con punto (D25.9).
 *  - Sugerencia: dado el texto libre de "Análisis"/diagnóstico, Claude vía Vertex (nunca la Developer
 *    API de Gemini: hallazgo H-004) propone hasta 3 códigos y solo se devuelven los que EXISTEN en el
 *    catálogo, con su descripción oficial. Sin Vertex no se sugiere nada (sin errores).
 */
final class DiagnosisCodingService
{
    /** Modelo rápido primero; si no responde en Vertex, Opus 5.5 (el que ya usa Exclie). */
    public const MODEL_CANDIDATES = ['claude-haiku-4-5@20251001', 'claude-haiku-4-5', 'claude-opus-5-5'];

    public const MAX_SUGGESTIONS = 3;

    private const SYSTEM_TYPE = ['CIE10' => 'icd10', 'CIE11' => 'icd11'];

    /** CIE-10 se guarda sin punto en el catálogo (D259); se muestra como D25.9. */
    public static function displayCode(string $system, ?string $code): string
    {
        $code = strtoupper(trim((string) $code));
        // El catálogo mexicano rellena con X las categorías de 3 caracteres (I10X = I10): se muestra I10.
        if ($system === 'icd10' && preg_match('/^([A-Z]\d{2})\.?X$/', $code, $m)) {
            return $m[1];
        }
        if ($system === 'icd10' && ! str_contains($code, '.') && strlen($code) > 3) {
            return substr($code, 0, 3).'.'.substr($code, 3);
        }

        return $code;
    }

    /** ¿Está cargado el catálogo oficial de ese tipo? (en local puede no estarlo) */
    public function catalogLoaded(string $type): bool
    {
        return Cache::remember("informes.catalog_loaded.{$type}", 86400,
            fn () => MedicalCatalog::query()->where('type', $type)->exists());
    }

    /**
     * Busca un código oficial en el catálogo.
     *
     * @param  'CIE10'|'CIE11'  $type
     * @return array{status: 'valid', code: string, description: string, catalog_id: int}|array{status: 'invalid'|'unverifiable'|'empty'}
     */
    public function verifyCode(string $type, ?string $code): array
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return ['status' => 'empty'];
        }
        if (! $this->catalogLoaded($type)) {
            return ['status' => 'unverifiable'];
        }

        $lookup = $type === 'CIE10' ? str_replace('.', '', $code) : $code;
        // I10 y I10X son el mismo código: el catálogo guarda las categorías de 3 caracteres con X.
        $candidates = $type === 'CIE10' && preg_match('/^[A-Z]\d{2}$/', $lookup) ? [$lookup, $lookup.'X'] : [$lookup];
        $row = MedicalCatalog::query()->where('type', $type)->whereIn('code', $candidates)->first(['id', 'code', 'description']);
        if (! $row) {
            return ['status' => 'invalid'];
        }

        return [
            'status' => 'valid',
            'code' => $type === 'CIE10' ? self::displayCode('icd10', $code) : $code,
            'description' => (string) $row->description,
            'catalog_id' => (int) $row->id,
        ];
    }

    /**
     * Sugiere códigos CIE-10/CIE-11 para un texto clínico libre. Solo devuelve los que existen en el
     * catálogo, listos para agregarse como diagnóstico (medical_catalog_id).
     *
     * @return list<array{id: int, type: string, code_system: string, code: string, display_code: string, description: string}>
     */
    public function suggestFromText(string $text, int $max = self::MAX_SUGGESTIONS): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
        if (mb_strlen($text) < 4 || ! VertexAnthropic::available()) {
            return [];
        }
        $text = mb_substr($text, 0, 2000);

        $key = 'dx_coding.suggest.'.md5($text);
        $proposed = Cache::get($key);
        if ($proposed === null) {
            $proposed = $this->askClaude($text);
            if ($proposed === null) {
                return []; // falla de red/modelo: no se cachea, se reintenta en la siguiente
            }
            Cache::put($key, $proposed, 86400);
        }

        $out = [];
        foreach ($proposed as $p) {
            $type = $p['sistema'] ?? null;
            if (! isset(self::SYSTEM_TYPE[$type])) {
                continue;
            }
            $check = $this->verifyCode($type, $p['codigo'] ?? null);
            if ($check['status'] !== 'valid' || isset($out[$check['catalog_id']])) {
                continue;
            }
            $out[$check['catalog_id']] = [
                'id' => $check['catalog_id'],
                'type' => $type,
                'code_system' => self::SYSTEM_TYPE[$type],
                'code' => $type === 'CIE10' ? str_replace('.', '', $check['code']) : $check['code'],
                'display_code' => $check['code'],
                'description' => $check['description'],
            ];
            if (count($out) >= $max) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * @return list<array{sistema: string, codigo: string}>|null códigos propuestos (sin verificar); null = falla
     */
    private function askClaude(string $text): ?array
    {
        $cachedModel = Cache::get('dx_coding.vertex_model');
        $candidates = $cachedModel ? [$cachedModel] : self::MODEL_CANDIDATES;

        foreach ($candidates as $model) {
            try {
                $resp = Http::withToken(VertexAnthropic::accessToken())
                    ->timeout(30)
                    ->connectTimeout(10)
                    ->post(VertexAnthropic::baseUrl()."/{$model}:rawPredict", [
                        'anthropic_version' => 'vertex-2023-10-16',
                        'max_tokens' => str_contains($model, 'opus') ? 8000 : 600,
                        'system' => $this->systemPrompt(),
                        'messages' => [['role' => 'user', 'content' => "Texto clínico del médico:\n\"\"\"\n{$text}\n\"\"\""]],
                    ]);
            } catch (\Throwable $e) {
                Log::warning('DiagnosisCoding: Vertex sin respuesta', ['model' => $model, 'error' => $e->getMessage()]);

                return null;
            }

            // Modelo no habilitado en Vertex → probar el siguiente candidato.
            if (in_array($resp->status(), [400, 403, 404], true) && ! $cachedModel) {
                Log::info('DiagnosisCoding: modelo no disponible en Vertex', ['model' => $model, 'status' => $resp->status()]);

                continue;
            }
            if (! $resp->successful()) {
                Log::warning('DiagnosisCoding: Vertex falló', ['model' => $model, 'status' => $resp->status()]);

                return null;
            }

            Cache::put('dx_coding.vertex_model', $model, 86400);

            return $this->parse(collect($resp->json('content') ?? [])->where('type', 'text')->pluck('text')->implode(''));
        }

        return null;
    }

    private function parse(string $answer): array
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        $json = ($start === false || $end === false) ? null : json_decode(substr($answer, $start, $end - $start + 1), true);
        $codes = is_array($json['codigos'] ?? null) ? $json['codigos'] : [];

        return array_values(array_filter(array_map(fn ($c) => is_array($c) ? [
            'sistema' => strtoupper(str_replace(['-', ' '], '', (string) ($c['sistema'] ?? ''))),
            'codigo' => strtoupper(trim((string) ($c['codigo'] ?? ''))),
        ] : null, array_slice($codes, 0, 6))));
    }

    private function systemPrompt(): string
    {
        return <<<'TXT'
Eres codificador clínico certificado en CIE-10 (OMS, versión usada en México) y CIE-11 (MMS).
Recibes el texto libre que un médico escribió como análisis o impresión diagnóstica.
Devuelve los diagnósticos que el médico AFIRMA (no los descartados, ni los diferenciales en duda, ni antecedentes resueltos), máximo 3, el principal primero.
Para cada uno da el código CIE-10 más específico que el texto sostenga y, si lo conoces con certeza, el CIE-11.
Si el texto no contiene un diagnóstico, devuelve la lista vacía. No inventes códigos.
Responde SOLO con JSON, sin texto adicional:
{"codigos":[{"sistema":"CIE10","codigo":"N80.0"},{"sistema":"CIE11","codigo":"GA10.0"}]}
TXT;
    }
}
