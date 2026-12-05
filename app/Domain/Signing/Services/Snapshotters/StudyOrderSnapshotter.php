<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Signing\Services\SnapshotParts;
use App\Models\Consultation;
use Illuminate\Validation\ValidationException;

/**
 * Solicitud de estudios de laboratorio/imagen firmada (NOM-229-SSA1 7.3.2; NOM-007-SSA3 4.6): estudios, indicaciones
 * y diagnóstico presuntivo. El diagnóstico va en el PDF (lo exige la solicitud) pero NO en la verificación pública.
 */
final class StudyOrderSnapshotter extends ConsultationSnapshotter
{
    public function type(): string
    {
        return 'study_order';
    }

    public function series(): string
    {
        return 'O';
    }

    public function supersedesPrevious(): bool
    {
        return true;
    }

    protected function content(Consultation $consultation, array $input): array
    {
        // toBase(): sin órdenes de texto libre, map() deja una Eloquent\Collection vacía y su merge() con arreglos truena
        // en getKey() (orden con solo estudios estructurados → 500). Hallado por demo-portal en el EMR demo, 2026-11-02.
        $studies = $consultation->orders()->get()->toBase()->map(fn ($o) => SnapshotParts::compact([
            'tipo' => (string) $o->type,
            'estudio' => SnapshotParts::plain($o->content),
            'indicaciones' => (string) $o->notes,
        ]))->merge($consultation->studyOrders()->get()->map(fn ($s) => SnapshotParts::compact([
            'tipo' => (string) $s->type,
            'estudio' => (string) $s->study_name,
            'indicaciones' => (string) $s->instructions,
        ])))->filter(fn ($s) => ($s['estudio'] ?? '') !== '')->values()->all();

        if (! $studies) {
            throw ValidationException::withMessages(['orden' => 'La consulta no tiene estudios solicitados.']);
        }

        return SnapshotParts::compact([
            'estudios' => $studies,
            'diagnostico_presuntivo' => $this->diagnoses($consultation) ?: (SnapshotParts::plain($consultation->assessment) ?: null),
        ]);
    }
}
