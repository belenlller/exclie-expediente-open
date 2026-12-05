<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Clinical\Actions\SignRadiologyReportAction;
use App\Domain\Signing\Contracts\DocumentSnapshotter;
use App\Domain\Signing\DTOs\DocumentDraft;
use App\Domain\Signing\Services\SnapshotParts;
use App\Models\RadiologyReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Informe radiológico firmado (NOM-229-SSA1 7.4.1: fechado, nombre, cédula y firma del médico). Una versión vigente:
 * tras una adenda se emite otra que cancela con firma la anterior. La verificación pública muestra solo modalidad y
 * región; hallazgos e impresión van únicamente en el PDF.
 */
final class RadiologyReportSnapshotter implements DocumentSnapshotter
{
    public function __construct(private readonly SignRadiologyReportAction $sign) {}

    public function type(): string
    {
        return 'radiology_report';
    }

    public function series(): string
    {
        return 'RX';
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
        /** @var RadiologyReport $source */
        $source->loadMissing(['patient', 'amendments.amendedBy:id,name']);
        if (trim((string) $source->findings_text) === '' && trim((string) $source->impression_text) === '') {
            throw ValidationException::withMessages(['informe' => 'El informe no tiene hallazgos ni impresión diagnóstica.']);
        }

        return new DocumentDraft($source, $source->patient, $source->organization_id, SnapshotParts::compact([
            'informe' => (int) $source->id,
            'estudio_uid' => (string) $source->study_instance_uid,
            'fecha_informe_utc' => $source->created_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
        ]), SnapshotParts::compact([
            'modalidad' => (string) $source->modality,
            'region' => (string) $source->body_part,
            'tecnica' => trim((string) $source->technique_text),
            'informacion_clinica' => trim((string) $source->clinical_info),
            'comparacion' => trim((string) $source->comparison_text),
            'hallazgos' => trim((string) $source->findings_text),
            'impresion' => trim((string) $source->impression_text),
            'elaboracion' => $source->generated_by === 'ai'
                ? 'Borrador elaborado con apoyo de inteligencia artificial'.($source->ai_model ? " ({$source->ai_model})" : '').'; revisado, corregido en su caso y firmado por el médico.'
                : null,
            'adendas' => $source->amendments->sortBy('id')->map(fn ($a) => SnapshotParts::compact([
                'fecha_utc' => $a->created_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'autor' => (string) ($a->amendedBy?->name ?? ''),
                'motivo' => trim((string) $a->reason),
            ]))->values()->all(),
        ]));
    }

    public function issued(User $doctor, Model $source): void
    {
        /** @var RadiologyReport $source */
        if ($source->canBeEdited()) {
            $this->sign->execute($source, $doctor);
        }
    }
}
