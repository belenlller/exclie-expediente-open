<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Signing\Services\SnapshotParts;
use App\Models\Consultation;
use Illuminate\Support\Carbon;

/**
 * Constancia médica (asistencia, aptitud, reposo). No sustituye la incapacidad oficial del IMSS/ISSSTE.
 * El periodo de reposo es lo único de su contenido que muestra la verificación pública (no es dato clínico).
 */
final class MedicalCertificateSnapshotter extends ConsultationSnapshotter
{
    public function type(): string
    {
        return 'medical_certificate';
    }

    public function series(): string
    {
        return 'CM';
    }

    protected function content(Consultation $consultation, array $input): array
    {
        return SnapshotParts::compact([
            'destinatario' => trim((string) ($input['destinatario'] ?? '')) ?: 'A quien corresponda',
            'cuerpo' => trim((string) $input['cuerpo']),
            'reposo_desde' => isset($input['reposo_desde']) ? Carbon::parse($input['reposo_desde'])->format('Y-m-d') : null,
            'reposo_hasta' => isset($input['reposo_hasta']) ? Carbon::parse($input['reposo_hasta'])->format('Y-m-d') : null,
        ]);
    }
}
