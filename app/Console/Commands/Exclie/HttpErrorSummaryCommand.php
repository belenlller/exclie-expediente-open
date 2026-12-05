<?php

namespace App\Console\Commands\Exclie;

use App\Domain\Privacy\Actions\SummarizeHttpErrorsAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * SGSI A.8.16: resumen de 403, 429 y 5xx de las últimas N horas, desde la
 * bitácora de acceso del nginx frontal. Si se pasa un umbral, deja un aviso en
 * la bitácora general (sin IPs ni rutas) y sale con código 1 para que un cron
 * o un vigía pueda alertar.
 */
class HttpErrorSummaryCommand extends Command
{
    protected $signature = 'exclie:seguridad:errores-http
        {--horas=24 : Horas hacia atrás}
        {--host= : Host a resumir (la bitácora del frontal mezcla sitios); por omisión, el de APP_URL}
        {--archivo=/var/log/nginx/access.log : Bitácora de acceso del nginx frontal}
        {--umbral-5xx= : Si las respuestas 5xx pasan de este número, avisa y sale con 1}
        {--umbral-ip= : Si una IP pasa de este número de 403+429, avisa y sale con 1}
        {--json : Imprime el resumen como JSON}';

    protected $description = 'Resume las respuestas 403, 429 y 5xx del nginx frontal por IP y por ruta, sin ids ni query string (SGSI A.8.16).';

    public function handle(SummarizeHttpErrorsAction $action): int
    {
        $hours = (string) $this->option('horas');
        if (! ctype_digit($hours) || (int) $hours < 1) {
            $this->error('--horas debe ser un entero de 1 o más.');

            return self::INVALID;
        }

        foreach (['umbral-5xx', 'umbral-ip'] as $opt) {
            $v = $this->option($opt);
            if ($v !== null && ! ctype_digit((string) $v)) {
                $this->error("--{$opt} debe ser un entero de 0 o más.");

                return self::INVALID;
            }
        }

        $file = (string) $this->option('archivo');
        if (! is_readable($file)) {
            $this->error("No se puede leer la bitácora: {$file}");

            return self::INVALID;
        }

        // Solo los literales de las rutas registradas salen tal cual; el resto
        // (slugs con nombre, términos de búsqueda) sale como {texto}.
        $known = SummarizeHttpErrorsAction::knownSegmentsFrom(
            array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes())
        );

        $host = (string) ($this->option('host') ?: (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'));
        $s = $action->execute($file, $host, (int) $hours, null, $known);

        if ($this->option('json')) {
            $this->line(json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            $this->info(sprintf(
                '%s, últimas %d h: %d peticiones; 403: %d, 429: %d, 5xx: %d%s.',
                $s['host'], $s['horas'], $s['lineas_del_host'], $s['total_403'], $s['total_429'], $s['total_5xx'],
                $s['ilegibles'] > 0 ? ", {$s['ilegibles']} línea(s) con otro formato" : ''
            ));
            if ($s['ips_403_429'] !== []) {
                $this->table(['IP', '403+429', '403', '429'], array_map(
                    fn (array $r) => [$r['ip'], $r['respuestas'], $r['r403'], $r['r429']], $s['ips_403_429']
                ));
            }
            if ($s['rutas_5xx'] !== []) {
                $this->table(['Método', 'Ruta', '5xx'], array_map(
                    fn (array $r) => [$r['metodo'], $r['ruta'], $r['respuestas']], $s['rutas_5xx']
                ));
            }
        }

        $limit5xx = $this->option('umbral-5xx');
        $limitIp = $this->option('umbral-ip');
        $over5xx = $limit5xx !== null && $s['total_5xx'] > (int) $limit5xx;
        $ipsOver = $limitIp === null ? 0 : count(array_filter(
            $s['ips_403_429'], fn (array $r) => $r['respuestas'] > (int) $limitIp
        ));

        if ($over5xx || $ipsOver > 0) {
            Log::warning('Errores HTTP sobre el umbral', [
                'host' => $s['host'],
                'horas' => $s['horas'],
                'total_5xx' => $s['total_5xx'],
                'total_403' => $s['total_403'],
                'total_429' => $s['total_429'],
                'ips_sobre_umbral' => $ipsOver,
                'umbrales' => ['5xx' => $limit5xx === null ? null : (int) $limit5xx, 'ip' => $limitIp === null ? null : (int) $limitIp],
            ]);
            $this->warn('Sobre el umbral: revisa la tabla.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
