<?php

namespace App\Domain\Privacy\Actions;

use Carbon\CarbonImmutable;

/**
 * SGSI A.8.16 (monitoreo): agrega las violaciones CSP que el colector
 * (`CspReportController`, canal `csp`) deja en `storage/logs/csp-report-AAAA-MM-DD.log`.
 *
 * Sustituye la agregación manual con `jq | sort | uniq -c` del inventario del
 * 2026-10-26 (anexo SGSI §6) por algo repetible y con prueba.
 *
 *  · Solo lee archivos; no toca la base de datos ni la red.
 *  · Agrupa por directiva + origen bloqueado + origen del documento. La IP que
 *    guarda el colector NO sale en el resumen (minimización, A.8.11/A.8.12).
 *  · Los días se toman del nombre del archivo (rotación diaria del canal).
 */
final class SummarizeCspReportsAction
{
    private const MESSAGE = 'CSP violation reported (report-only)';

    /**
     * @return array{
     *     desde: string,
     *     hasta: string,
     *     archivos: int,
     *     total: int,
     *     ilegibles: int,
     *     grupos: array<int, array{directive: string, blocked_uri: string, document_uri: string, reportes: int}>
     * }
     */
    public function execute(string $directory, int $days, ?CarbonImmutable $today = null): array
    {
        $days = max(1, $days);
        $today = ($today ?? CarbonImmutable::now())->startOfDay();
        $from = $today->subDays($days - 1);

        $groups = [];
        $total = 0;
        $unreadable = 0;
        $files = 0;

        foreach ($this->filesInRange($directory, $from, $today) as $path) {
            $files++;
            $handle = @fopen($path, 'rb');
            if ($handle === false) {
                continue;
            }

            while (($line = fgets($handle)) !== false) {
                if (! str_contains($line, self::MESSAGE)) {
                    continue;
                }

                $context = $this->context($line);
                if ($context === null) {
                    $unreadable++;

                    continue;
                }

                $directive = $this->text($context['directive'] ?? null);
                $blocked = $this->text($context['blocked_uri'] ?? null);
                $document = $this->text($context['document_uri'] ?? null);
                $key = $directive."\0".$blocked."\0".$document;

                $groups[$key] ??= [
                    'directive' => $directive,
                    'blocked_uri' => $blocked,
                    'document_uri' => $document,
                    'reportes' => 0,
                ];
                $groups[$key]['reportes']++;
                $total++;
            }

            fclose($handle);
        }

        $groups = array_values($groups);
        usort($groups, fn (array $a, array $b) => [$b['reportes'], $a['directive'], $a['blocked_uri']]
            <=> [$a['reportes'], $b['directive'], $b['blocked_uri']]);

        return [
            'desde' => $from->toDateString(),
            'hasta' => $today->toDateString(),
            'archivos' => $files,
            'total' => $total,
            'ilegibles' => $unreadable,
            'grupos' => $groups,
        ];
    }

    /** @return array<int, string> */
    private function filesInRange(string $directory, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $paths = glob(rtrim($directory, '/').'/csp-report-*.log') ?: [];
        $selected = [];

        foreach ($paths as $path) {
            if (! preg_match('/csp-report-(\d{4}-\d{2}-\d{2})\.log$/', $path, $m)) {
                continue;
            }
            $date = $m[1];
            if ($date >= $from->toDateString() && $date <= $to->toDateString()) {
                $selected[] = $path;
            }
        }

        sort($selected);

        return $selected;
    }

    /**
     * Extrae el contexto JSON de una línea de Monolog:
     * `[fecha] entorno.WARNING: CSP violation reported (report-only) {contexto} {extra o []}`.
     * Se prueba cada `}` desde el final hasta que el tramo decodifique como objeto.
     */
    private function context(string $line): ?array
    {
        $start = strpos($line, '{', strpos($line, self::MESSAGE));
        if ($start === false) {
            return null;
        }

        $end = strlen($line);
        while (($end = strrpos(substr($line, 0, $end), '}')) !== false && $end > $start) {
            $decoded = json_decode(substr($line, $start, $end - $start + 1), true);
            if (is_array($decoded) && array_key_exists('directive', $decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function text(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '(vacío)';
        }

        return mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '', 0, 200);
    }
}
