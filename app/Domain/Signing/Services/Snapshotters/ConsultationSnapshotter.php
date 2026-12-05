<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Signing\Contracts\DocumentSnapshotter;
use App\Domain\Signing\DTOs\DocumentDraft;
use App\Models\Consultation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Base de los documentos que nacen de una consulta (orden, informe, referencia, constancia, nota). */
abstract class ConsultationSnapshotter implements DocumentSnapshotter
{
    public function patientVisible(): bool
    {
        return true;
    }

    public function supersedesPrevious(): bool
    {
        return false;
    }

    public function issued(User $doctor, Model $source): void {}

    public function draft(User $doctor, Model $source, array $input): DocumentDraft
    {
        /** @var Consultation $source */
        $source->loadMissing('patient');

        return new DocumentDraft($source, $source->patient, $source->organization_id, [
            // Hora de pared del consultorio, tal cual (ver consulted_at, 2026-10-14).
            'fecha_consulta' => $source->consulted_at?->format('Y-m-d H:i'),
            'consulta' => (int) $source->id,
        ], $this->content($source, $input));
    }

    abstract protected function content(Consultation $consultation, array $input): array;

    /** Diagnósticos codificados de la consulta como texto ("CIE — descripción"). */
    protected function diagnoses(Consultation $consultation): array
    {
        return $consultation->diagnoses()->get()
            ->map(fn ($d) => trim(($d->code ? "{$d->code} — " : '').$d->description).($d->is_primary ? ' (principal)' : ''))
            ->filter()->values()->all();
    }
}
