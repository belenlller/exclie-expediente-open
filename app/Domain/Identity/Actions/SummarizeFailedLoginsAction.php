<?php

namespace App\Domain\Identity\Actions;

use App\Models\UserLoginLog;
use Carbon\CarbonImmutable;

/**
 * SGSI A.8.16 (monitoreo): agrega los intentos de acceso fallidos de user_login_logs (status 'failed': contraseña
 * equivocada, cuenta inexistente e intentos rechazados por el bloqueo de 5) en una ventana de N horas.
 *
 * Dos vistas: por IP (fuerza bruta o relleno de credenciales desde un origen; cuántas cuentas distintas probó) y por
 * cuenta existente (ataque repartido contra una cuenta; desde cuántas IPs). Los correos tecleados no salen en el
 * resumen: las cuentas inexistentes solo se cuentan, y las existentes van por user_id.
 */
final class SummarizeFailedLoginsAction
{
    /**
     * @return array{desde: string, hasta: string, horas: int, total: int, cuentas_inexistentes: int,
     *     por_ip: list<array{ip: string, intentos: int, cuentas: int, primero: string, ultimo: string}>,
     *     por_cuenta: list<array{user_id: int, intentos: int, ips: int, ultimo: string}>}
     */
    public function execute(int $hours, ?CarbonImmutable $now = null, int $limit = 20): array
    {
        $hasta = $now ?? CarbonImmutable::now();
        $desde = $hasta->subHours($hours);

        $base = fn () => UserLoginLog::query()
            ->where('status', 'failed')
            ->where('occurred_at', '>=', $desde)
            ->where('occurred_at', '<=', $hasta);

        $total = $base()->count();
        $inexistentes = $base()->whereNull('user_id')->count();

        // Cuenta distinta = user_id si existe; si no, el correo tecleado en minúsculas (solo para contar, no se devuelve).
        $porIp = $base()
            ->selectRaw("ip_address, COUNT(*) AS intentos, COUNT(DISTINCT COALESCE(CAST(user_id AS CHAR), LOWER(COALESCE(email_attempted, '')))) AS cuentas, MIN(occurred_at) AS primero, MAX(occurred_at) AS ultimo")
            ->groupBy('ip_address')
            ->orderByDesc('intentos')
            ->orderBy('ip_address')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'ip' => (string) $r->ip_address,
                'intentos' => (int) $r->intentos,
                'cuentas' => (int) $r->cuentas,
                'primero' => (string) $r->primero,
                'ultimo' => (string) $r->ultimo,
            ])
            ->values()
            ->all();

        $porCuenta = $base()
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) AS intentos, COUNT(DISTINCT ip_address) AS ips, MAX(occurred_at) AS ultimo')
            ->groupBy('user_id')
            ->orderByDesc('intentos')
            ->orderBy('user_id')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'user_id' => (int) $r->user_id,
                'intentos' => (int) $r->intentos,
                'ips' => (int) $r->ips,
                'ultimo' => (string) $r->ultimo,
            ])
            ->values()
            ->all();

        return [
            'desde' => $desde->toDateTimeString(),
            'hasta' => $hasta->toDateTimeString(),
            'horas' => $hours,
            'total' => $total,
            'cuentas_inexistentes' => $inexistentes,
            'por_ip' => $porIp,
            'por_cuenta' => $porCuenta,
        ];
    }
}
