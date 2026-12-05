<?php

namespace App\Domain\Clinical\Services;

use App\Models\ReferenceRange;
use App\Models\Patient;
use App\Models\PatientAnthropometric;

final class VitalSignsService
{
    /**
     * Series para las gráficas del portal del paciente.
     *
     * Desde 2026-11-09 junta los signos de las consultas con `patient_anthropometrics` (peso, talla, IMC, cintura,
     * grasa) vía VitalSeriesMerger: un punto por fecha, gana la consulta si ese día tiene valor. Antes solo leía las
     * consultas y el peso capturado en Dietas/Nutrición no aparecía. Toma lo MÁS RECIENTE (antes: las 200 consultas
     * más viejas). Cada punto conserva `source` ('consulta' | 'antropometria') y `derived` en IMC calculado.
     */
    public function getChartData(Patient $patient): array
    {
        $consultations = $patient->consultations()
            ->whereNotNull('consulted_at')
            ->orderByDesc('consulted_at')
            ->limit(200)
            ->get();

        $anthropometrics = PatientAnthropometric::query()
            ->where('patient_id', $patient->id)
            ->whereNotNull('recorded_at')
            ->orderByDesc('recorded_at')
            ->limit(300)
            ->get();

        $s = app(VitalSeriesMerger::class)->merge($consultations, $anthropometrics);

        $simple = fn (array $points) => array_map(fn ($p) => array_filter([
            'date' => $p['date'],
            'value' => $p['value'],
            'source' => $p['source'],
            'derived' => $p['derived'] ?? null,
        ], fn ($v) => $v !== null), $points);

        return [
            'weight' => $simple($s['weight']),
            'bmi' => $simple($s['bmi']),
            'height_last' => VitalSeriesMerger::latest($s['height'])['value'] ?? null,
            'waist' => $simple($s['waist']),
            'body_fat' => $simple($s['body_fat']),
            'glucose' => $simple($s['glucose']),
            'blood_pressure' => array_map(fn ($p) => [
                'date' => $p['date'],
                'systolic' => $p['value'],
                'diastolic' => $p['value2'],
            ], $s['bp']),
            'oxygen' => $simple($s['sat']),
            'pulse' => $simple($s['pulse']),
            'temperature' => $simple($s['temp']),
            'respiratory_rate' => $simple($s['resp']),
        ];
    }

    public function getReferenceRanges(Patient $patient): array
    {
        $ageMonths = $patient->age_in_months ?? 0;
        $sex = $patient->sex ?? '*';

        $ranges = ReferenceRange::where('age_min_months', '<=', $ageMonths)
            ->where('age_max_months', '>=', $ageMonths)
            ->whereIn('sex', [$sex, '*'])
            ->get();

        $result = [];
        foreach ($ranges as $r) {
            if (! isset($result[$r->vital_key]) || $r->sex !== '*') {
                $result[$r->vital_key] = [
                    'vital' => $r->vital_key,
                    'unit' => $r->unit,
                    'normal' => [(float) $r->normal_min, (float) $r->normal_max],
                    'warn' => [(float) $r->warn_min, (float) $r->warn_max],
                    'critical' => [(float) $r->critical_min, (float) $r->critical_max],
                    'notes' => $r->notes,
                ];
            }
        }

        return $result;
    }
}
