<?php

namespace App\Console\Commands\Exclie;

use App\Domain\Identity\Actions\SummarizeFailedLoginsAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * SGSI A.8.16: resumen de intentos de acceso fallidos (user_login_logs) de las últimas N horas, por IP y por cuenta.
 * Sale con código 1 y deja un aviso en la bitácora general (sin IPs ni correos) si una IP o una cuenta pasa de su
 * umbral, para que un cron o un vigía pueda alertar. Hermano de exclie:seguridad:csp-resumen.
 */
class FailedLoginSummaryCommand extends Command
{
    protected $signature = 'exclie:seguridad:accesos-fallidos
        {--horas=24 : Horas hacia atrás}
        {--umbral-ip= : Si una IP pasa de este número de intentos fallidos, avisa y sale con código 1}
        {--umbral-cuenta= : Si una cuenta existente pasa de este número de intentos fallidos, avisa y sale con código 1}
        {--json : Imprime el resumen como JSON}';

    protected $description = 'Resume los intentos de acceso fallidos por IP y por cuenta, sin correos (SGSI A.8.16).';

    public function handle(SummarizeFailedLoginsAction $action): int
    {
        $hours = (int) $this->option('horas');
        if ($hours < 1) {
            $this->error('--horas debe ser 1 o más.');

            return self::INVALID;
        }

        $umbralIp = $this->option('umbral-ip');
        $umbralCuenta = $this->option('umbral-cuenta');
        foreach (['--umbral-ip' => $umbralIp, '--umbral-cuenta' => $umbralCuenta] as $nombre => $valor) {
            if ($valor !== null && ! ctype_digit((string) $valor)) {
                $this->error("{$nombre} debe ser un entero de 0 o más.");

                return self::INVALID;
            }
        }

        $summary = $action->execute($hours);

        if ($this->option('json')) {
            $this->line(json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            $this->info(sprintf(
                'Accesos fallidos del %s al %s (UTC): %d intento(s), %d a cuentas que no existen.',
                $summary['desde'],
                $summary['hasta'],
                $summary['total'],
                $summary['cuentas_inexistentes']
            ));
            if ($summary['por_ip'] !== []) {
                $this->table(
                    ['IP', 'Intentos', 'Cuentas distintas', 'Primero', 'Último'],
                    array_map(fn (array $g) => [$g['ip'], $g['intentos'], $g['cuentas'], $g['primero'], $g['ultimo']], $summary['por_ip'])
                );
            }
            if ($summary['por_cuenta'] !== []) {
                $this->table(
                    ['user_id', 'Intentos', 'IPs distintas', 'Último'],
                    array_map(fn (array $g) => [$g['user_id'], $g['intentos'], $g['ips'], $g['ultimo']], $summary['por_cuenta'])
                );
            }
        }

        $ipsSobre = $umbralIp === null ? 0
            : count(array_filter($summary['por_ip'], fn (array $g) => $g['intentos'] > (int) $umbralIp));
        $cuentasSobre = $umbralCuenta === null ? 0
            : count(array_filter($summary['por_cuenta'], fn (array $g) => $g['intentos'] > (int) $umbralCuenta));

        if ($ipsSobre > 0 || $cuentasSobre > 0) {
            Log::warning('Accesos fallidos sobre el umbral', [
                'horas' => $hours,
                'total' => $summary['total'],
                'ips_sobre_umbral' => $ipsSobre,
                'cuentas_sobre_umbral' => $cuentasSobre,
                'umbral_ip' => $umbralIp === null ? null : (int) $umbralIp,
                'umbral_cuenta' => $umbralCuenta === null ? null : (int) $umbralCuenta,
            ]);
            $this->warn("{$ipsSobre} IP(s) y {$cuentasSobre} cuenta(s) sobre el umbral.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
