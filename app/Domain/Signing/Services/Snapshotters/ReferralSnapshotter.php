<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Signing\Services\SnapshotParts;
use App\Models\Consultation;

/**
 * Nota de referencia / contrarreferencia (NOM-004-SSA3 D.4 / 7.3 traslado): establecimiento que envía y que recibe,
 * motivo de envío, resumen clínico, impresión diagnóstica y terapéutica empleada.
 */
final class ReferralSnapshotter extends ConsultationSnapshotter
{
    public function type(): string
    {
        return 'referral';
    }

    public function series(): string
    {
        return 'REF';
    }

    protected function content(Consultation $consultation, array $input): array
    {
        return SnapshotParts::compact([
            'modalidad' => ($input['modalidad'] ?? 'referencia') === 'contrarreferencia' ? 'contrarreferencia' : 'referencia',
            'establecimiento_envia' => trim((string) ($input['establecimiento_envia'] ?? '')),
            'establecimiento_destino' => trim((string) $input['establecimiento_destino']),
            'servicio_destino' => trim((string) ($input['servicio_destino'] ?? '')),
            'motivo' => trim((string) $input['motivo']),
            'resumen_clinico' => trim((string) $input['resumen_clinico']),
            'impresion_diagnostica' => trim((string) ($input['impresion_diagnostica'] ?? '')),
            'terapeutica_empleada' => trim((string) ($input['terapeutica_empleada'] ?? '')),
        ]);
    }
}
