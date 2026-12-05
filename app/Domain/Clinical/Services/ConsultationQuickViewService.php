<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * "Consultas anteriores" sin salir de la consulta actual: lista corta con signos vitales y la
 * nota completa en un diálogo (comentario de una médica usuaria, 2026-10-20: "cómo me devuelvo a una nota
 * anterior sin salirme de la actual, para ver hasta el peso"). Solo lectura; respeta la
 * ConsultationPolicy (médico separado del equipo no ve consultas ajenas).
 */
final class ConsultationQuickViewService
{
    private const VITALS = ['weight_kg', 'height_m', 'bmi', 'bp_systolic', 'bp_diastolic', 'pulse', 'respiratory_rate',
        'temperature_c', 'oxygen_saturation', 'glucose_mg_dl'];

    /** @return list<array<string, mixed>> */
    public function recent(Patient $patient, User $user, ?int $excludeId = null, int $limit = 30): array
    {
        return Consultation::query()
            ->where('patient_id', $patient->id)
            ->where('organization_id', $patient->organization_id)
            ->when($excludeId, fn ($q) => $q->whereKeyNot($excludeId))
            ->with('doctor:id,first_name,paternal_last_name')
            ->latest('consulted_at')
            ->limit($limit)
            ->get()
            ->filter(fn (Consultation $c) => $user->can('view', $c))
            ->map(fn (Consultation $c) => [
                'id' => $c->id,
                'consulted_at' => $c->consulted_at?->format('Y-m-d\TH:i:s'),
                'visit_kind' => $c->visit_kind,
                'specialty_code' => $c->specialty_code,
                'reason' => Str::limit((string) $c->reason, 140),
                'doctor' => $c->doctor ? trim($c->doctor->first_name.' '.$c->doctor->paternal_last_name) : null,
            ] + $c->only(self::VITALS))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public function detail(Consultation $c): array
    {
        $c->loadMissing(['diagnoses', 'prescriptions', 'doctor:id,first_name,paternal_last_name']);

        return [
            'id' => $c->id,
            'consulted_at' => $c->consulted_at?->format('Y-m-d\TH:i:s'),
            'visit_kind' => $c->visit_kind,
            'specialty_code' => $c->specialty_code,
            'doctor' => $c->doctor ? trim($c->doctor->first_name.' '.$c->doctor->paternal_last_name) : null,
            'notes' => array_filter([
                'Motivo' => $c->reason,
                'Subjetivo (S)' => $c->subjective,
                'Objetivo (O)' => $c->objective,
                'Exploración física' => $c->physical_exam,
                'Análisis (A)' => $c->assessment,
                'Plan (P)' => $c->plan,
                'Notas' => $c->extra_notes,
            ], fn ($v) => filled($v)),
            'diagnoses' => $c->diagnoses->map(fn ($d) => [
                'code' => $d->code_system === 'custom' ? null : $d->code,
                'description' => $d->description,
                'is_primary' => (bool) $d->is_primary,
            ])->values()->all(),
            'prescriptions' => $c->prescriptions->map(fn ($p) => [
                'medication' => $p->medication,
                'indication' => trim(implode(' ', array_filter([$p->dosage, $p->frequency, $p->duration]))),
                'notes' => $p->notes,
            ])->values()->all(),
            'specialty' => $this->specialtyRows(is_array($c->specialty_data) ? $c->specialty_data : []),
        ] + $c->only(self::VITALS);
    }

    /**
     * specialty_data aplanado a filas {etiqueta, valor}, solo con lo capturado. Tolera las formas
     * por sección (gyn/ob) y la plana de FileMaker.
     *
     * @return list<array{label: string, value: string}>
     */
    private function specialtyRows(array $data, string $prefix = ''): array
    {
        $rows = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if (array_is_list($value)) {
                    $value = implode(', ', array_filter($value, 'is_scalar'));
                } else {
                    array_push($rows, ...$this->specialtyRows($value, $prefix.$this->label((string) $key).' › '));

                    continue;
                }
            }
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $text = is_bool($value) ? ($value ? 'Sí' : 'No') : (string) $value;
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m)) {
                $text = "{$m[3]}/{$m[2]}/{$m[1]}";
            }
            $rows[] = ['label' => $prefix.$this->label((string) $key), 'value' => $text];
        }

        return $rows;
    }

    private function label(string $key): string
    {
        return [
            'gyn' => 'Antecedentes ginecológicos', 'ob_history' => 'Historia obstétrica', 'exam' => 'Exploración',
            'sonografia' => 'Sonografía', 'studies' => 'Estudios', 'seguimiento' => 'Seguimiento',
            'embarazo' => 'Embarazo', 'evolucion' => 'Evolución', 'fum' => 'FUM', 'fpp' => 'FPP', 'ivsa' => 'IVSA',
            'mpf' => 'MPF', 'lui' => 'LUI', 'fup' => 'FUP', 'fuc' => 'FUC', 'fua' => 'FUA', 'sdg' => 'SDG',
            'afu' => 'AFU', 'fcf' => 'FCF', 'pap_fecha' => 'Papanicolaou (fecha)', 'pap_resultado' => 'PAP resultado',
            'mamografia_fecha' => 'Mamografía (fecha)', 'peso_fetal_gr' => 'Peso fetal (g)',
            'f_prox_cita' => 'Próxima cita', 'proxima_cita' => 'Próxima cita',
        ][$key] ?? Str::ucfirst(str_replace('_', ' ', $key));
    }
}
