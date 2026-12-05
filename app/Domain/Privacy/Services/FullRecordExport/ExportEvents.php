<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Models\FullRecordExport;
use Illuminate\Http\Request;

/**
 * Bitácora de «Mi copia» con los registradores que ya existen:
 *  - audit_logs (ClinicalAuditLogger): copia_completa.solicitada, .lista, .descargada, .borrada, .caducada, .fallida;
 *  - patient_record_views (PatientAccessLogger): una lectura `copia_completa` por cada paciente que entra en la copia,
 *    a nombre de quien la pidió, para que el expediente de cada paciente muestre que salió en una copia.
 *
 * Los eventos del sistema (lista, caducada, fallida) van sin actor; el contexto dice a quién pertenece la copia.
 * Ningún evento lleva la contraseña ni datos de pacientes.
 */
final class ExportEvents
{
    public const PATIENT_ACTION = 'copia_completa';

    public static function byUser(string $action, FullRecordExport $export, Request $request, array $context = []): void
    {
        ClinicalAuditLogger::log($action, $export, $request, self::context($export, $context));
    }

    public static function bySystem(string $action, FullRecordExport $export, array $context = []): void
    {
        ClinicalAuditLogger::log($action, $export, self::request($export, withUser: false), self::context($export, $context));
    }

    public static function patientIncluded(int $patientId, Request $request): void
    {
        PatientAccessLogger::log($patientId, self::PATIENT_ACTION, $request);
    }

    /** Petición sintética para los registradores cuando el evento ocurre en la cola o en consola. */
    public static function request(FullRecordExport $export, bool $withUser = true): Request
    {
        $request = Request::create('/v2/mi-copia', 'POST', [], [], [], [
            'REMOTE_ADDR' => $withUser ? ($export->requested_ip ?: '127.0.0.1') : '127.0.0.1',
            'HTTP_USER_AGENT' => $withUser ? (string) ($export->user_agent ?: 'Exclie (copia completa)') : 'Exclie (copia completa)',
        ]);
        if ($withUser) {
            $owner = $export->user;
            $request->setUserResolver(fn () => $owner);
        }

        return $request;
    }

    private static function context(FullRecordExport $export, array $extra): array
    {
        return array_merge([
            'copia' => $export->uuid,
            'pedida_por' => $export->user_id,
            'alcance' => $export->scope,
        ], $extra);
    }
}
