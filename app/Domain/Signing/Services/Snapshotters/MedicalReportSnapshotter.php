<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Signing\Services\SnapshotParts;
use App\Models\Consultation;

/** Informe médico redactado por el médico (resumen clínico para el paciente u otra institución). */
final class MedicalReportSnapshotter extends ConsultationSnapshotter
{
    public function type(): string
    {
        return 'medical_report';
    }

    public function series(): string
    {
        return 'IM';
    }

    protected function content(Consultation $consultation, array $input): array
    {
        return SnapshotParts::compact([
            'titulo' => trim((string) ($input['titulo'] ?? '')) ?: 'Informe médico',
            'destinatario' => trim((string) ($input['destinatario'] ?? '')),
            'cuerpo' => trim((string) $input['cuerpo']),
            'diagnostico' => trim((string) ($input['diagnostico'] ?? '')),
        ]);
    }
}
