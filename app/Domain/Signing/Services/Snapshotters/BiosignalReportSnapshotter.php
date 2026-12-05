<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Signing\Contracts\DocumentSnapshotter;
use App\Domain\Signing\DTOs\DocumentDraft;
use App\Domain\Signing\Services\SnapshotParts;
use App\Models\BiosignalStudy;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Informe del especialista sobre un estudio de bioseñales (EEG, ECG…): texto que redacta y firma el médico, NO una
 * interpretación automática. Una versión vigente por estudio. La verificación pública muestra solo el tipo de estudio.
 */
final class BiosignalReportSnapshotter implements DocumentSnapshotter
{
    public function type(): string
    {
        return 'biosignal_report';
    }

    public function series(): string
    {
        return 'BS';
    }

    public function patientVisible(): bool
    {
        return true;
    }

    public function supersedesPrevious(): bool
    {
        return true;
    }

    public function draft(User $doctor, Model $source, array $input): DocumentDraft
    {
        /** @var BiosignalStudy $source */
        $source->loadMissing('patient');

        return new DocumentDraft($source, $source->patient, $source->organization_id, SnapshotParts::compact([
            'estudio' => (int) $source->id,
            'fecha_estudio_utc' => $source->created_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'consulta' => $source->consultation_id ? (int) $source->consultation_id : null,
        ]), SnapshotParts::compact([
            'tipo_estudio' => mb_strtoupper((string) $source->file_type),
            'especialidad' => (string) ($source->specialty !== 'general' ? $source->specialty : ''),
            'tecnica' => trim((string) ($input['tecnica'] ?? '')),
            'hallazgos' => trim((string) $input['hallazgos']),
            'conclusion' => trim((string) $input['conclusion']),
            'recomendaciones' => trim((string) ($input['recomendaciones'] ?? '')),
            'elaboracion' => 'Interpretación del médico especialista; no es una interpretación automática.',
        ]));
    }

    public function issued(User $doctor, Model $source): void {}
}
