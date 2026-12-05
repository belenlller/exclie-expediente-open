<?php

declare(strict_types=1);

namespace App\Domain\Nutrition\Services;

/**
 * Calculadora de gasto energético con tres métodos (hoja clínica de la
 * una nutrióloga usuaria, nutrición/bariatría):
 *
 * - mifflin:         TMB Mifflin–St Jeor (1990) × factor de actividad.
 * - harris_benedict: GEB Harris-Benedict + ETA (GEB×0.10) + AF (GEB×(factor−1)).
 * - quick:           método rápido — Mujeres peso×24, Hombres peso×23, × factor.
 *
 * Además cálculos de peso: ideal (talla²×23 H / ×21 M), ajustado
 * ((actual−ideal)/3 + ideal), IMC y ICC (cintura/cadera).
 *
 * Sexo se acepta como 'M', 'F', 'masculino', 'femenino' (case insensitive).
 */
class CalorieCalculatorService
{
    public const METHODS = [
        'mifflin' => 'Mifflin–St Jeor',
        'harris_benedict' => 'Harris-Benedict (+ETA)',
        'quick' => 'Método rápido (peso × 23/24)',
    ];
    public const ACTIVITY_LEVELS = [
        'sedentary' => ['factor' => 1.2, 'label' => 'Sedentario (sin ejercicio)'],
        'light' => ['factor' => 1.375, 'label' => 'Actividad ligera (1-3 días/sem)'],
        'moderate' => ['factor' => 1.55, 'label' => 'Actividad moderada (3-5 días/sem)'],
        'very_active' => ['factor' => 1.725, 'label' => 'Muy activo (6-7 días/sem)'],
        'extra_active' => ['factor' => 1.9, 'label' => 'Atleta / trabajo físico pesado'],
    ];

    public const GOALS = [
        'maintain' => ['delta' => 0, 'label' => 'Mantener peso'],
        'mild_loss' => ['delta' => -250, 'label' => 'Bajar peso suave (-0.25 kg/sem)'],
        'loss' => ['delta' => -500, 'label' => 'Bajar peso (-0.5 kg/sem)'],
        'aggressive_loss' => ['delta' => -750, 'label' => 'Bajar peso rápido (-0.75 kg/sem)'],
        'mild_gain' => ['delta' => 250, 'label' => 'Subir peso suave (+0.25 kg/sem)'],
        'gain' => ['delta' => 500, 'label' => 'Subir peso (+0.5 kg/sem)'],
    ];

    /**
     * Rangos de la hoja dietosintética de una nutrióloga usuaria (proteína/grasa/CHO como
     * % del VCT) + kcal por gramo. La proteína admite además dosis por peso
     * corporal (1.2–2 g/kg). Defaults pensados para bariatría: proteína por peso
     * (1.2 g/kg) y grasa 25%, dejando el CHO como remanente para que la suma
     * cierre exacto contra el VCT.
     */
    public const MACRO_RANGES = [
        'protein_pct' => ['min' => 0.15, 'max' => 0.20, 'default' => 0.175],
        'fat_pct' => ['min' => 0.20, 'max' => 0.25, 'default' => 0.25],
        'cho_pct' => ['min' => 0.45, 'max' => 0.55], // informativo; en práctica es remanente
        'protein_g_per_kg' => ['min' => 1.2, 'max' => 2.0, 'default' => 1.2],
    ];

    public const KCAL_PER_GRAM = ['protein' => 4, 'cho' => 4, 'fat' => 9];

    public const FIBER_G_PER_1000_KCAL = 14;   // Fibra (g) = VCT / 1000 × 14
    public const WATER_ML_PER_KG = ['min' => 30, 'max' => 35]; // Agua (mL) = peso × 30–35

    /**
     * Basal Metabolic Rate via Mifflin-St Jeor (1990).
     * Masculino: 10·W + 6.25·H − 5·age + 5
     * Femenino:  10·W + 6.25·H − 5·age − 161
     */
    public function bmr(float $weightKg, float $heightCm, int $age, string $sex): float
    {
        $s = strtolower($sex);
        $isMale = in_array($s, ['m', 'masculino', 'male', 'h', 'hombre'], true);

        $base = 10 * $weightKg + 6.25 * $heightCm - 5 * $age;

        return round($base + ($isMale ? 5 : -161), 1);
    }

    public function tdee(float $bmr, string $activityLevel): float
    {
        $factor = self::ACTIVITY_LEVELS[$activityLevel]['factor'] ?? 1.2;

        return round($bmr * $factor, 1);
    }

    /**
     * GEB Harris-Benedict (versión de la hoja clínica).
     * Hombres: 66.47 + 13.75·W + 5.0·H − 6.74·edad
     * Mujeres: 665.1 + 9.56·W + 1.85·H − 4.68·edad
     */
    public function gebHarrisBenedict(float $weightKg, float $heightCm, int $age, string $sex): float
    {
        $geb = $this->isMale($sex)
            ? 66.47 + 13.75 * $weightKg + 5.0 * $heightCm - 6.74 * $age
            : 665.1 + 9.56 * $weightKg + 1.85 * $heightCm - 4.68 * $age;

        return round($geb, 1);
    }

    /**
     * Método rápido: Mujeres peso×24, Hombres peso×23 (hoja clínica).
     */
    public function quickEstimate(float $weightKg, string $sex): float
    {
        return round($weightKg * ($this->isMale($sex) ? 23 : 24), 1);
    }

    /**
     * Cálculos de peso de la hoja clínica: ideal, ajustado, IMC y ICC.
     */
    public function weightMetrics(float $weightKg, float $heightCm, string $sex, ?float $waistCm = null, ?float $hipCm = null): array
    {
        $heightM = $heightCm / 100;
        $ideal = $heightM > 0
            ? round($heightM * $heightM * ($this->isMale($sex) ? 23 : 21), 1)
            : null;

        return [
            'ideal_weight_kg' => $ideal,
            'adjusted_weight_kg' => $ideal !== null ? round(($weightKg - $ideal) / 3 + $ideal, 1) : null,
            'bmi' => $heightM > 0 ? round($weightKg / ($heightM * $heightM), 1) : null,
            'whr' => ($waistCm && $hipCm && $hipCm > 0) ? round($waistCm / $hipCm, 2) : null,
        ];
    }

    private function isMale(string $sex): bool
    {
        return in_array(strtolower($sex), ['m', 'masculino', 'male', 'h', 'hombre'], true);
    }

    public function targetCalories(float $tdee, string $goal): int
    {
        $delta = self::GOALS[$goal]['delta'] ?? 0;
        // Round to nearest 50 kcal — easier to reason about clinically.
        return (int) (round(($tdee + $delta) / 50) * 50);
    }

    /**
     * Reparto de macronutrientes a partir del VCT (hoja dietosintética de una nutrióloga usuaria).
     *
     * Proteína: por peso corporal (g/kg) si llega $proteinGPerKg, o por % del VCT.
     *           OJO: es g por kilogramo de PESO, no por edad.
     * Grasa:    por % del VCT.
     * CHO:      remanente = VCT − kcal_proteína − kcal_grasa (garantiza que sume el VCT).
     * Fibra:    VCT / 1000 × 14.
     * Agua:     peso × 30–35 mL (rango + punto medio).
     *
     * Si la proteína + grasa elegidas exceden el VCT, el CHO saldría negativo:
     * se reporta en `warnings` y el CHO se piso en 0.
     *
     * @param  float       $vctKcal       Valor Calórico Total objetivo (kcal).
     * @param  float       $weightKg      Peso corporal (para proteína g/kg y agua).
     * @param  float|null  $proteinGPerKg Si se define, proteína = peso × este factor.
     * @param  float|null  $proteinPct    % del VCT para proteína (0.15–0.20). Ignorado si hay g/kg.
     * @param  float|null  $fatPct        % del VCT para grasa (0.20–0.25).
     */
    public function macros(
        float $vctKcal,
        float $weightKg,
        ?float $proteinGPerKg = null,
        ?float $proteinPct = null,
        ?float $fatPct = null,
    ): array {
        $warnings = [];

        // Defaults clínicos: proteína por peso (1.2 g/kg), grasa 25%.
        if ($proteinGPerKg === null && $proteinPct === null) {
            $proteinGPerKg = self::MACRO_RANGES['protein_g_per_kg']['default'];
        }
        $fatPct ??= self::MACRO_RANGES['fat_pct']['default'];

        // --- Proteína ---
        if ($proteinGPerKg !== null) {
            $proteinMethod = 'per_kg';
            $proteinG = round($weightKg * $proteinGPerKg, 1);
        } else {
            $proteinMethod = 'percent';
            $proteinG = round($vctKcal * $proteinPct / self::KCAL_PER_GRAM['protein'], 1);
        }
        $proteinKcal = round($proteinG * self::KCAL_PER_GRAM['protein'], 1);

        // --- Grasa ---
        $fatKcal = round($vctKcal * $fatPct, 1);
        $fatG = round($fatKcal / self::KCAL_PER_GRAM['fat'], 1);

        // --- CHO: remanente ---
        $choKcal = round($vctKcal - $proteinKcal - $fatKcal, 1);
        if ($choKcal < 0) {
            $warnings[] = 'La proteína y grasa elegidas superan el VCT; el carbohidrato quedó en 0. Reduce el factor de proteína o el % de grasa.';
            $choKcal = 0.0;
        }
        $choG = round($choKcal / self::KCAL_PER_GRAM['cho'], 1);

        // % efectivos sobre el VCT (para que el médico vea el reparto real).
        $pct = fn (float $kcal): float => $vctKcal > 0 ? round($kcal / $vctKcal * 100, 1) : 0.0;

        return [
            'vct_kcal' => round($vctKcal, 1),
            'protein' => [
                'grams' => $proteinG,
                'kcal' => $proteinKcal,
                'pct' => $pct($proteinKcal),
                'method' => $proteinMethod,
                'g_per_kg' => $proteinGPerKg !== null ? round($proteinGPerKg, 2) : round($proteinG / max($weightKg, 0.001), 2),
            ],
            'fat' => [
                'grams' => $fatG,
                'kcal' => $fatKcal,
                'pct' => $pct($fatKcal),
            ],
            'cho' => [
                'grams' => $choG,
                'kcal' => $choKcal,
                'pct' => $pct($choKcal),
            ],
            'fiber_g' => round($vctKcal / 1000 * self::FIBER_G_PER_1000_KCAL, 1),
            'water_ml' => [
                'min' => (int) round($weightKg * self::WATER_ML_PER_KG['min']),
                'max' => (int) round($weightKg * self::WATER_ML_PER_KG['max']),
                'mid' => (int) round($weightKg * (self::WATER_ML_PER_KG['min'] + self::WATER_ML_PER_KG['max']) / 2),
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * Full one-shot calc returning the breakdown for the UI.
     *
     * $method: mifflin (default) | harris_benedict | quick.
     * Para harris_benedict el GET se arma como GEB + ETA(10%) + AF(GEB×(factor−1)),
     * tal como lo maneja la hoja clínica; para los otros dos es base × factor.
     */
    public function calculate(
        float $weightKg,
        float $heightCm,
        int $age,
        string $sex,
        string $activity,
        string $goal,
        string $method = 'mifflin',
        ?float $waistCm = null,
        ?float $hipCm = null,
        ?float $proteinGPerKg = null,
        ?float $proteinPct = null,
        ?float $fatPct = null,
    ): array {
        $factor = self::ACTIVITY_LEVELS[$activity]['factor'] ?? 1.2;
        $eta = null;
        $afKcal = null;

        switch ($method) {
            case 'harris_benedict':
                $bmr = $this->gebHarrisBenedict($weightKg, $heightCm, $age, $sex);
                $eta = round($bmr * 0.10, 1);
                $afKcal = round($bmr * ($factor - 1), 1);
                $tdee = round($bmr + $eta + $afKcal, 1);
                break;
            case 'quick':
                $bmr = $this->quickEstimate($weightKg, $sex);
                $tdee = round($bmr * $factor, 1);
                break;
            default:
                $method = 'mifflin';
                $bmr = $this->bmr($weightKg, $heightCm, $age, $sex);
                $tdee = $this->tdee($bmr, $activity);
        }

        $target = $this->targetCalories($tdee, $goal);

        return [
            'method' => $method,
            'method_label' => self::METHODS[$method],
            'bmr' => $bmr,
            'eta' => $eta,
            'af_kcal' => $afKcal,
            'tdee' => $tdee,
            'target_kcal' => $target,
            'activity_factor' => $factor,
            'activity_label' => self::ACTIVITY_LEVELS[$activity]['label'] ?? null,
            'goal_label' => self::GOALS[$goal]['label'] ?? null,
            'goal_delta_kcal' => self::GOALS[$goal]['delta'] ?? 0,
            'weight' => $this->weightMetrics($weightKg, $heightCm, $sex, $waistCm, $hipCm),
            'macros' => $this->macros((float) $target, $weightKg, $proteinGPerKg, $proteinPct, $fatPct),
        ];
    }
}
