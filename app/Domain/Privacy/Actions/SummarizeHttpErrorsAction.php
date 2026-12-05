<?php

namespace App\Domain\Privacy\Actions;

use Carbon\CarbonImmutable;

/**
 * SGSI A.8.16 (monitoreo): agrega las respuestas 403, 429 y 5xx de la bitácora
 * de acceso del nginx frontal del servidor.
 *
 * Formato esperado (`log_format main` de `frontal.conf`, desde 2026-11-26):
 *   $time_iso8601 $remote_addr $scheme $host "$request" $status $body_bytes_sent $request_time "$http_user_agent"
 *
 *  · Solo lee el archivo; no toca la base de datos ni la red.
 *  · Filtra por host (la bitácora del frontal mezcla todos los sitios).
 *  · Las rutas salen sin query string y con los segmentos que parecen
 *    identificadores (números, UUID, hex largos) cambiados por `{id}`, para que
 *    el resumen no lleve ids de pacientes ni términos de búsqueda (A.8.11).
 *  · Si se pasa la lista de segmentos conocidos (los literales de las rutas
 *    registradas de la app), cualquier otro segmento sale como `{texto}`: así
 *    un slug con nombre (`/pacientes/juan-perez`) tampoco se cuela.
 *  · Las IPs sí salen en el grupo 403/429: son el dato para bloquear abuso.
 *  · Líneas con otro formato (p. ej. el anterior al 26-nov, sin hora) se
 *    cuentan como ilegibles y no se adivinan.
 */
final class SummarizeHttpErrorsAction
{
    private const LINE = '/^(\S+) (\S+) (\S+) (\S+) "([^"]*)" (\d{3}) /';

    private const TOP = 20;

    /**
     * @return array{
     *     host: string,
     *     horas: int,
     *     desde: string,
     *     hasta: string,
     *     lineas_del_host: int,
     *     ilegibles: int,
     *     por_estado: array<string, int>,
     *     total_403: int,
     *     total_429: int,
     *     total_5xx: int,
     *     ips_403_429: array<int, array{ip: string, respuestas: int, r403: int, r429: int}>,
     *     rutas_5xx: array<int, array{metodo: string, ruta: string, respuestas: int}>
     * }
     */
    /**
     * @param  array<int, string>|null  $knownSegments  literales de las rutas de la app; null = sin lista
     */
    public function execute(string $file, string $host, int $hours, ?CarbonImmutable $now = null, ?array $knownSegments = null): array
    {
        $known = $knownSegments === null ? null : array_fill_keys(array_map('strtolower', $knownSegments), true);

        $hours = max(1, $hours);
        $now = $now ?? CarbonImmutable::now();
        $from = $now->subHours($hours);

        $byStatus = [];
        $ips = [];
        $routes = [];
        $hostLines = 0;
        $unreadable = 0;

        $handle = is_readable($file) ? @fopen($file, 'rb') : false;
        if ($handle !== false) {
            while (($line = fgets($handle)) !== false) {
                if (! preg_match(self::LINE, $line, $m)) {
                    if (trim($line) !== '') {
                        $unreadable++;
                    }

                    continue;
                }

                [, $time, $ip, , $lineHost, $request, $status] = $m;

                if (strcasecmp($lineHost, $host) !== 0) {
                    continue;
                }

                try {
                    $at = CarbonImmutable::parse($time);
                } catch (\Throwable) {
                    $unreadable++;

                    continue;
                }

                if ($at->lessThan($from) || $at->greaterThan($now)) {
                    continue;
                }

                $hostLines++;
                $code = (int) $status;

                if ($code !== 403 && $code !== 429 && $code < 500) {
                    continue;
                }

                $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;

                if ($code === 403 || $code === 429) {
                    $ips[$ip] ??= ['ip' => $ip, 'respuestas' => 0, 'r403' => 0, 'r429' => 0];
                    $ips[$ip]['respuestas']++;
                    $ips[$ip][$code === 403 ? 'r403' : 'r429']++;

                    continue;
                }

                [$method, $path] = $this->request($request, $known);
                $key = $method.' '.$path;
                $routes[$key] ??= ['metodo' => $method, 'ruta' => $path, 'respuestas' => 0];
                $routes[$key]['respuestas']++;
            }
            fclose($handle);
        }

        ksort($byStatus);
        $ips = array_values($ips);
        usort($ips, fn ($a, $b) => [$b['respuestas'], $a['ip']] <=> [$a['respuestas'], $b['ip']]);
        $routes = array_values($routes);
        usort($routes, fn ($a, $b) => [$b['respuestas'], $a['ruta']] <=> [$a['respuestas'], $b['ruta']]);

        $total5xx = 0;
        foreach ($byStatus as $status => $count) {
            if ((int) $status >= 500) {
                $total5xx += $count;
            }
        }

        return [
            'host' => $host,
            'horas' => $hours,
            'desde' => $from->toIso8601String(),
            'hasta' => $now->toIso8601String(),
            'lineas_del_host' => $hostLines,
            'ilegibles' => $unreadable,
            'por_estado' => $byStatus,
            'total_403' => $byStatus['403'] ?? 0,
            'total_429' => $byStatus['429'] ?? 0,
            'total_5xx' => $total5xx,
            'ips_403_429' => array_slice($ips, 0, self::TOP),
            'rutas_5xx' => array_slice($routes, 0, self::TOP),
        ];
    }

    /**
     * "GET /v2/patients/123?q=x HTTP/1.1" → ['GET', '/v2/patients/{id}'].
     *
     * @param  array<string, true>|null  $known
     * @return array{0: string, 1: string}
     */
    private function request(string $request, ?array $known): array
    {
        $parts = explode(' ', $request);
        $method = preg_match('/^[A-Z]{3,7}$/', $parts[0] ?? '') ? $parts[0] : '?';
        $target = $parts[1] ?? '';
        $path = strtok($target, '?#');

        if (! is_string($path) || ! str_starts_with($path, '/')) {
            return [$method, '(ilegible)'];
        }

        $segments = array_map(
            fn (string $s) => match (true) {
                (bool) preg_match('/^(\d+|[0-9a-f]{8}-[0-9a-f-]{27}|[0-9A-Za-z]{26}|[0-9a-f]{16,})$/i', $s) => '{id}',
                str_contains($s, '%') || str_contains($s, '@') => '{texto}',
                $s === '' || $known === null || isset($known[strtolower($s)]) => $s,
                default => '{texto}',
            },
            explode('/', $path)
        );

        return [$method, mb_substr(implode('/', $segments), 0, 120)];
    }

    /**
     * Literales de una lista de URIs de rutas ("v2/patients/{patient}" → v2, patients).
     *
     * @param  iterable<string>  $uris
     * @return array<int, string>
     */
    public static function knownSegmentsFrom(iterable $uris): array
    {
        $segments = [];
        foreach ($uris as $uri) {
            foreach (explode('/', (string) $uri) as $s) {
                if ($s !== '' && ! str_contains($s, '{')) {
                    $segments[strtolower($s)] = true;
                }
            }
        }

        return array_keys($segments);
    }
}
