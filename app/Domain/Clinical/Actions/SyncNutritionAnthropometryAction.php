<?php

namespace App\Domain\Clinical\Actions;

use App\Models\Consultation;
use App\Models\PatientAnthropometric;
use Illuminate\Support\Facades\Log;

/**
 * Cuando una consulta de especialidad Nutrición/Bariatría trae el bloque de
 * antropometría extendida (specialty_data.antropometria), sincroniza:
 *
 * 1. Una medición en patient_anthropometrics (la usa la calculadora de gasto
 *    energético del módulo de Dietas: peso/talla/cintura/cadera → GET, ICC).
 * 2. Los signos vitales de la consulta (peso/talla/IMC) si están vacíos,
 *    para no capturar doble.
 *
 * Idempotente por (patient_id, recorded_at de la consulta): re-guardar la
 * consulta actualiza la misma medición, no duplica.
 */
final class SyncNutritionAnthropometryAction
{
    public function execute(Consultation $consultation): void
    {
        $ant = $this->block($consultation);
        if ($ant === null) {
            return;
        }

        $peso = $this->num($ant['peso_kg'] ?? null);
        $tallaM = $this->num($ant['talla_m'] ?? null);

        try {
            // 1. Medición antropométrica (fuente para Dietas / calculadora GET y para el Panel del paciente)
            $this->upsertMeasurement($consultation);

            // 2. Somatometría de la consulta si el médico no la llenó aparte
            $dirty = false;
            if ($peso !== null && ! $consultation->weight_kg) {
                $consultation->weight_kg = $peso;
                $dirty = true;
            }
            if ($tallaM !== null && ! $consultation->height_m) {
                $consultation->height_m = $tallaM;
                $dirty = true;
            }
            if (! $consultation->bmi && $this->num($ant['imc'] ?? null) !== null) {
                $consultation->bmi = $this->num($ant['imc']);
                $dirty = true;
            }
            if ($dirty) {
                $consultation->save();
            }
        } catch (\Throwable $e) {
            // Sincronización auxiliar: nunca debe tumbar el guardado de la consulta.
            Log::warning('SyncNutritionAnthropometry: fallo no crítico', [
                'consultation_id' => $consultation->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Solo el paso 1 (la medición en patient_anthropometrics), sin tocar la consulta. Lo usa el
     * respaldo `exclie:panel-paciente --backfill` sobre consultas ya cerradas (NOM-004: no se editan).
     * Idempotente por (patient_id, recorded_at). Devuelve la medición o null si no hay bloque.
     */
    public function upsertMeasurement(Consultation $consultation): ?PatientAnthropometric
    {
        $ant = $this->block($consultation);
        if ($ant === null) {
            return null;
        }

        $tallaM = $this->num($ant['talla_m'] ?? null);

        return PatientAnthropometric::updateOrCreate(
            [
                'patient_id' => $consultation->patient_id,
                'recorded_at' => $consultation->consulted_at ?? $consultation->created_at,
            ],
            [
                'recorded_by_user_id' => $consultation->created_by_user_id,
                'weight_kg' => $this->num($ant['peso_kg'] ?? null),
                'height_cm' => $tallaM !== null ? round($tallaM * 100, 1) : null,
                'bmi' => $this->num($ant['imc'] ?? null),
                'body_fat_pct' => $this->num($ant['grasa_pct'] ?? null),
                'waist_cm' => $this->num($ant['cintura_cm'] ?? null),
                'hip_cm' => $this->num($ant['cadera_cm'] ?? null),
                'neck_cm' => $this->num($ant['cuello_cm'] ?? null),
                'notes' => 'Antropometría de consulta #'.$consultation->id.' (Nutrición/Bariatría)',
            ],
        );
    }

    /** Bloque `specialty_data.antropometria` con peso o talla, o null si la consulta no aplica. */
    public function block(Consultation $consultation): ?array
    {
        if ($consultation->specialty_code !== 'nutrition_bariatric') {
            return null;
        }

        $ant = data_get($consultation->specialty_data, 'antropometria', []);
        if (! is_array($ant)) {
            return null;
        }

        if ($this->num($ant['peso_kg'] ?? null) === null && $this->num($ant['talla_m'] ?? null) === null) {
            return null;
        }

        return $ant;
    }

    private function num(mixed $v): ?float
    {
        return is_numeric($v) ? (float) $v : null;
    }
}
