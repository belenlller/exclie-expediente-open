<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Consultation;
use App\Models\PatientAnthropometric;

/**
 * Junta en series por fecha los signos de las consultas y la antropometría (`patient_anthropometrics`).
 *
 * Por qué existe (2026-11-09): peso, talla e IMC se capturan también fuera de la consulta (módulo de Dietas,
 * consulta de Nutrición vía SyncNutritionAnthropometryAction, cargas de datos). Quien leía solo las columnas de la
 * consulta mostraba la tendencia de peso vacía o incompleta. Lo usan el portal del paciente (VitalSignsService) y
 * debe usarlo el panel clínico del médico (PatientPanelService, rama fix/panel-paciente-medico-2026-11-09): las
 * reglas son las mismas que acordamos ahí para que médico y paciente vean los mismos números.
 *
 * Reglas:
 *  - Un punto por fecha (día del consultorio) y por métrica.
 *  - La antropometría entra primero; si ese día hay consulta CON valor para esa métrica, gana la consulta.
 *    Si hay dos registros de la misma fuente el mismo día, gana el último en orden cronológico.
 *  - Valores nulos, vacíos, no numéricos o ≤ 0 se ignoran (no borran un valor bueno del mismo día).
 *  - Talla en metros. IMC faltante se deriva de peso / talla² con la talla registrada más cercana anterior (o la
 *    primera conocida) y se marca `derived`; tallas fuera de 0.4–2.5 m no se usan.
 *  - Cada serie queda en orden cronológico y recortada a los últimos $limit puntos.
 *
 * Clase pura: no consulta la base; recibe colecciones ya filtradas por visibilidad.
 */
final class VitalSeriesMerger
{
    public const METRICS = ['weight', 'bmi', 'height', 'waist', 'body_fat', 'bp', 'pulse', 'resp', 'temp', 'sat', 'glucose'];

    /**
     * @param  iterable<Consultation>  $consultations
     * @param  iterable<PatientAnthropometric>  $anthropometrics
     * @return array<string, list<array{date: string, value: float, value2?: float, source: string, derived?: bool}>>
     */
    public function merge(iterable $consultations, iterable $anthropometrics, int $limit = 60): array
    {
        $byMetric = array_fill_keys(self::METRICS, []);

        foreach ($this->chronological($anthropometrics, 'recorded_at') as $a) {
            $date = $a->recorded_at->format('Y-m-d');
            $this->put($byMetric['weight'], $date, $a->weight_kg, 'antropometria');
            $this->put($byMetric['bmi'], $date, $a->bmi, 'antropometria');
            $this->put($byMetric['height'], $date, $a->height_cm ? round((float) $a->height_cm / 100, 2) : null, 'antropometria');
            $this->put($byMetric['waist'], $date, $a->waist_cm, 'antropometria');
            $this->put($byMetric['body_fat'], $date, $a->body_fat_pct, 'antropometria');
        }

        foreach ($this->chronological($consultations, 'consulted_at') as $c) {
            // consulted_at es hora de pared (sin zona): su fecha es la del consultorio.
            $date = $c->consulted_at->format('Y-m-d');
            $this->put($byMetric['weight'], $date, $c->weight_kg, 'consulta');
            $this->put($byMetric['bmi'], $date, $c->bmi, 'consulta');
            $this->put($byMetric['height'], $date, $c->height_m, 'consulta');
            $this->put($byMetric['pulse'], $date, $c->pulse, 'consulta');
            $this->put($byMetric['resp'], $date, $c->respiratory_rate, 'consulta');
            $this->put($byMetric['temp'], $date, $c->temperature_c, 'consulta');
            $this->put($byMetric['sat'], $date, $c->oxygen_saturation, 'consulta');
            $this->put($byMetric['glucose'], $date, $c->glucose_mg_dl, 'consulta');
            if ($this->positive($c->bp_systolic) && $this->positive($c->bp_diastolic)) {
                $byMetric['bp'][$date] = [
                    'date' => $date,
                    'value' => (float) $c->bp_systolic,
                    'value2' => (float) $c->bp_diastolic,
                    'source' => 'consulta',
                ];
            }
        }

        $this->deriveBmi($byMetric);

        return array_map(function (array $points) use ($limit) {
            ksort($points);

            return array_slice(array_values($points), -$limit);
        }, $byMetric);
    }

    /** Último punto de una serie (el más reciente) o null. */
    public static function latest(array $series): ?array
    {
        return $series === [] ? null : $series[array_key_last($series)];
    }

    private function chronological(iterable $items, string $dateField): array
    {
        $list = [];
        foreach ($items as $item) {
            if ($item->{$dateField}) {
                $list[] = $item;
            }
        }
        usort($list, fn ($a, $b) => $a->{$dateField} <=> $b->{$dateField});

        return $list;
    }

    private function positive(mixed $value): bool
    {
        return $value !== null && $value !== '' && is_numeric($value) && (float) $value > 0;
    }

    private function put(array &$series, string $date, mixed $value, string $source): void
    {
        if (! $this->positive($value)) {
            return;
        }

        $series[$date] = ['date' => $date, 'value' => round((float) $value, 2), 'source' => $source];
    }

    private function deriveBmi(array &$byMetric): void
    {
        if ($byMetric['height'] === []) {
            return;
        }

        $heights = $byMetric['height'];
        ksort($heights);

        foreach ($byMetric['weight'] as $date => $w) {
            if (isset($byMetric['bmi'][$date])) {
                continue;
            }

            $height = null;
            foreach ($heights as $hDate => $h) {
                if ($hDate <= $date || $height === null) {
                    $height = $h['value'];
                }
                if ($hDate > $date) {
                    break;
                }
            }

            if ($height === null || $height < 0.4 || $height > 2.5) {
                continue;
            }

            $byMetric['bmi'][$date] = [
                'date' => $date,
                'value' => round($w['value'] / ($height * $height), 1),
                'source' => $w['source'],
                'derived' => true,
            ];
        }
    }
}
