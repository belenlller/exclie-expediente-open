<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services\Specialty;

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\PatientAntecedent;

/**
 * Antecedentes gineco-obstétricos con los que abre una consulta Ginecológica/Obstétrica nueva.
 *
 * La paciente ya trae su antecedente GINECOLÓGICO (FileMaker o capturado a mano) y lo que se
 * escribió en su última consulta ginecológica; antes el formulario abría vacío y parecía que
 * "no tenía antecedentes capturados" (comentario de una médica usuaria, 2026-10-20). Precedencia: lo de la
 * última consulta gana sobre el antecedente. La FUM no se precarga: cambia en cada visita (la
 * obstétrica la propone ObstetricContextService).
 */
final class GynObHistoryPrefillService
{
    /** Columna del antecedente → clave del formulario ginecológico ('gyn'). */
    private const GYN = [
        'menarca' => 'menarca', 'ivsa' => 'ivsa', 'mpf' => 'mpf', 'ciclos_regulares' => 'ciclos_regulares',
        'duracion_ciclo' => 'duracion_ciclo', 'dias_sangrado' => 'dias_sangrado', 'ritmo' => 'ritmo',
        'dismenorrea' => 'dismenorrea', 'lui' => 'lui', 'pap_fecha' => 'pap_fecha', 'pap_resultado' => 'pap_resultado',
        'mamografia_fecha' => 'mamografia_fecha', 'mamografia_resultado' => 'mamografia_resultado',
    ];

    /** Columna del antecedente → clave de la historia obstétrica ('ob_history'). */
    private const OB_HISTORY = [
        'gestas' => 'gestas', 'partos' => 'partos', 'cesareas' => 'cesareas', 'abortos' => 'abortos',
        'embarazos_ectopicos' => 'ectopicos', 'fup' => 'fup', 'fuc' => 'fuc', 'causa_cesarea' => 'causa_cesarea',
        'fua' => 'fua', 'lactancia' => 'lactancia', 'tiempo_lactancia' => 'tiempo_lactancia',
    ];

    /**
     * @return array{gyn: array<string, mixed>, ob_history: array<string, mixed>, resumen: ?string}
     */
    public function forPatient(?Patient $patient, int $orgId): array
    {
        $out = ['gyn' => [], 'ob_history' => [], 'resumen' => null];
        if (! $patient) {
            return $out;
        }

        $antecedent = PatientAntecedent::query()
            ->where('patient_id', $patient->id)
            ->where('antecedent_type', 'GINECOLOGICO')
            ->latest('updated_at')
            ->first();

        if ($antecedent) {
            $out['gyn'] = $this->pick($antecedent, self::GYN);
            $out['ob_history'] = $this->pick($antecedent, self::OB_HISTORY);
            $out['resumen'] = trim(collect([$antecedent->description, $antecedent->notas_ginecologicas])
                ->filter(fn ($v) => filled($v))->implode("\n")) ?: null;
        }

        $last = Consultation::query()
            ->where('patient_id', $patient->id)
            ->where('organization_id', $orgId)
            ->where('specialty_code', 'gyn')
            ->latest('consulted_at')
            ->first(['id', 'specialty_data']);
        $data = is_array($last?->specialty_data) ? $last->specialty_data : [];
        foreach (['gyn' => array_values(self::GYN), 'ob_history' => array_values(self::OB_HISTORY)] as $section => $keys) {
            foreach ($keys as $key) {
                $v = $data[$section][$key] ?? null;
                if ($v !== null && $v !== '') {
                    $out[$section][$key] = $v;
                }
            }
        }

        return $out;
    }

    /** @param array<string, string> $map */
    private function pick(PatientAntecedent $a, array $map): array
    {
        $values = [];
        foreach ($map as $column => $key) {
            $v = $a->getAttribute($column);
            if ($v === null || $v === '') {
                continue;
            }
            $values[$key] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        }

        return $values;
    }
}
