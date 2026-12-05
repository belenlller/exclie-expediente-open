<?php

namespace App\Domain\Signing\Services\Snapshotters;

use App\Domain\Signing\Services\SnapshotParts;
use App\Domain\Signing\DTOs\DocumentDraft;
use App\Models\Consultation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Nota de consulta firmada (NOM-004-SSA3 6.2 / 4.4 firma del médico): SOAP, signos vitales, diagnósticos, tratamiento
 * y addendums existentes. NO la recibe el paciente (patient_visible=false) y la verificación pública no muestra nada
 * de su contenido. La consulta se puede seguir editando con historial: firmar de nuevo tras un cambio emite otra
 * versión y cancela con firma la anterior (una sola vigente). La firma el autor o el médico titular.
 */
final class ConsultationNoteSnapshotter extends ConsultationSnapshotter
{
    private const VITALS = [
        'pulse' => 'fc_lpm', 'bp_systolic' => 'ta_sistolica', 'bp_diastolic' => 'ta_diastolica', 'respiratory_rate' => 'fr_rpm',
        'temperature_c' => 'temperatura_c', 'oxygen_saturation' => 'spo2', 'glucose_mg_dl' => 'glucosa_mg_dl',
        'weight_kg' => 'peso_kg', 'height_m' => 'talla_m', 'bmi' => 'imc',
    ];

    public function type(): string
    {
        return 'consultation_note';
    }

    public function series(): string
    {
        return 'NC';
    }

    public function patientVisible(): bool
    {
        return false;
    }

    public function supersedesPrevious(): bool
    {
        return true;
    }

    public function draft(User $doctor, Model $source, array $input): DocumentDraft
    {
        if (! $doctor->can('addendum', $source)) {
            throw new AuthorizationException('Solo el autor de la consulta o el médico titular firman la nota.');
        }

        return parent::draft($doctor, $source, $input);
    }

    protected function content(Consultation $consultation, array $input): array
    {
        $vitals = [];
        foreach (self::VITALS as $col => $key) {
            if ($consultation->{$col} !== null && $consultation->{$col} !== '') {
                $vitals[$key] = (string) $consultation->{$col};
            }
        }

        $content = SnapshotParts::compact([
            'motivo' => SnapshotParts::plain($consultation->reason),
            'subjetivo' => SnapshotParts::plain($consultation->subjective),
            'objetivo' => SnapshotParts::plain($consultation->objective),
            'revision_sistemas' => SnapshotParts::plain($consultation->review_of_systems),
            'exploracion_fisica' => SnapshotParts::plain($consultation->physical_exam),
            'analisis' => SnapshotParts::plain($consultation->assessment),
            'plan' => SnapshotParts::plain($consultation->plan),
            'notas' => SnapshotParts::plain($consultation->extra_notes),
            'signos_vitales' => $vitals,
            'diagnosticos' => $this->diagnoses($consultation),
            'tratamiento' => $consultation->prescriptions()->get()->map(fn ($p) => collect([
                $p->medication, $p->dosage, $p->route ? 'vía '.$p->route : null, $p->frequency, $p->duration ? 'durante '.$p->duration : null,
            ])->filter()->implode(' · '))->values()->all(),
            'addendums' => $consultation->addendums()->with('createdBy:id,name')->orderBy('id')->get()->map(fn ($a) => SnapshotParts::compact([
                'fecha_utc' => $a->created_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'autor' => (string) ($a->createdBy?->name ?? ''),
                'texto' => SnapshotParts::plain($a->content),
            ]))->values()->all(),
        ]);

        if (! array_intersect_key($content, array_flip(['motivo', 'subjetivo', 'objetivo', 'analisis', 'plan', 'diagnosticos']))) {
            throw ValidationException::withMessages(['nota' => 'La consulta está vacía: captura al menos el motivo, la nota SOAP o un diagnóstico.']);
        }

        return $content;
    }
}
